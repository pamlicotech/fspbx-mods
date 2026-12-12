<?php

namespace App\Http\Controllers;

use App\Services\Auth\PermissionService;
use App\Services\Firmware\FirmwareCatalog;
use App\Services\Firmware\ProvisioningFirmwareResolver;
use App\Services\Wallpaper\WallpaperSyncService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class FirmwareManagerController extends Controller
{
    private function domain(Request $request): string
    {
        $user = $request->user();
        $permissions = app(PermissionService::class);
        $domain = (string) $request->session()->get('domain_uuid');

        abort_unless($user && Str::isUuid($domain) &&
            $permissions->userHasPermission($user, 'domain_all', (string) $user->domain_uuid) &&
            $permissions->userCanAccessDomain($user, $domain), 403);

        if ($request->isMethod('POST') && $request->input('domain_uuid') !== $domain) {
            throw ValidationException::withMessages([
                'domain_uuid' => 'The active domain changed. Reopen Firmware Manager and try again.',
            ]);
        }

        return $domain;
    }

    private function templates()
    {
        return DB::table('provisioning_templates')->select('vendor', 'name')
            ->distinct()->orderBy('vendor')->orderBy('name');
    }

    private function devices(string $domain)
    {
        return DB::table('v_devices as d')
            ->leftJoin('provisioning_templates as p', 'd.device_template_uuid', '=', 'p.template_uuid')
            ->leftJoin('phone_firmware_overrides as o', function ($join) {
                $join->on('d.device_uuid', '=', 'o.device_uuid')->on('d.domain_uuid', '=', 'o.domain_uuid');
            })
            ->where('d.domain_uuid', $domain)
            ->select(
                'd.device_uuid', 'd.device_label', 'd.device_address', 'd.device_vendor',
                'd.device_model', 'd.device_firmware_version', 'd.device_provisioned_agent',
                'd.device_provisioned_date', 'p.vendor as template_vendor', 'p.name as template_name',
                'o.release_id'
            );
    }

    private function phone(object $device): array
    {
        $vendor = strtolower((string) $device->device_vendor);
        $configured = FirmwareCatalog::model((string) $device->device_model);
        [$reported, $version] = ProvisioningFirmwareResolver::reportedPhone(
            $vendor, (string) $device->device_provisioned_agent
        );
        $model = $reported ?: $configured;
        $problem = match (true) {
            $reported !== '' && $configured !== '' && $reported !== $configured => 'Configured and reported models differ',
            $model === '' => 'Model unknown',
            !ProvisioningFirmwareResolver::supportsTemplate(
                $vendor, (string) $device->template_vendor, (string) $device->template_name
            ) => 'Firmware updates unavailable for this template',
            default => null,
        };

        return [
            'id' => $device->device_uuid,
            'label' => $device->device_label,
            'mac' => $device->device_address,
            'vendor' => $vendor,
            'model' => $model,
            'firmware' => $version ?: $device->device_firmware_version,
            'reported_at' => $device->device_provisioned_date,
            'release_id' => $device->release_id,
            'problem' => $problem,
        ];
    }

    private function compatible(array $phone, object $release): bool
    {
        return !$phone['problem'] && $phone['vendor'] === $release->vendor &&
            in_array($phone['model'], FirmwareCatalog::models($release), true) &&
            str_ends_with(strtolower($release->filename), '.rom');
    }

    public function index(Request $request)
    {
        $domain = $this->domain($request);
        $releases = FirmwareCatalog::visibleReleases($domain)->orderByDesc('id')->get();
        $devices = $this->devices($domain)->orderBy('d.device_label')->orderBy('d.device_address')->get();

        return Inertia::render('FirmwareManager', [
            'domain' => $domain,
            'domainName' => $request->session()->get('domain_name'),
            'devices' => $devices->map(function ($device) use ($releases) {
                $phone = $this->phone($device);
                $phone['available'] = $releases->filter(fn ($release) => $this->compatible($phone, $release))
                    ->pluck('id')->values();
                return $phone;
            }),
            'releases' => $releases->map(fn ($release) => [
                'id' => $release->id,
                'vendor' => $release->vendor,
                'version' => $release->version,
                'models' => FirmwareCatalog::models($release),
                'custom' => $release->domain_uuid !== null,
                'source' => $release->source_url,
                'download' => route('firmware-manager.download', [
                    'sha256' => $release->sha256, 'filename' => $release->filename,
                ]),
            ]),
            'templates' => $this->templates()->get()->groupBy('vendor')->map(fn ($templates) => $templates->pluck('name')),
            'sources' => config('phone-firmware-sources', []),
            'bulkUrl' => route('firmware-manager.bulk'),
            'assignUrl' => route('firmware-manager.assign'),
            'uploadUrl' => route('firmware-manager.upload'),
            'status' => $request->session()->get('firmware_status'),
        ]);
    }

    public function upload(Request $request)
    {
        $domain = $this->domain($request);
        $data = $request->validate([
            'vendor' => ['required', 'string', Rule::in($this->templates()->get()->pluck('vendor')->unique()->all())],
            'version' => 'required|string|max:80',
            'models' => 'required|string|max:2000',
            'source_url' => 'nullable|url:https|max:2048',
            'firmware' => 'required|file|min:1|max:524288',
        ]);
        $models = array_values(array_unique(array_map(
            [FirmwareCatalog::class, 'model'],
            preg_split('/[,\r\n]+/', $data['models'], -1, PREG_SPLIT_NO_EMPTY)
        )));
        if (!$models || count($models) > 100 || array_filter(
            $models, fn ($model) => !preg_match('/\A[A-Z0-9][A-Z0-9 ._+-]{0,49}\z/', $model)
        )) {
            throw ValidationException::withMessages(['models' => 'Enter up to 100 valid, exact models.']);
        }

        $file = $request->file('firmware');
        $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', $file->getClientOriginalName());
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,149}\z/', $filename)) {
            throw ValidationException::withMessages(['firmware' => 'Use a valid firmware filename.']);
        }

        DB::table('phone_firmware_releases')->insert([
            'domain_uuid' => $domain,
            'vendor' => $data['vendor'],
            'version' => $data['version'],
            'models' => json_encode($models, JSON_THROW_ON_ERROR),
            'filename' => $filename,
            'sha256' => FirmwareCatalog::store($file),
            'source_url' => $data['source_url'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('firmware_status', 'Custom release added to this domain.');
    }

    public function assign(Request $request)
    {
        $domain = $this->domain($request);
        $data = $request->validate([
            'device_uuid' => 'required|uuid',
            'release_id' => 'nullable|integer',
            'update_now' => 'required|boolean',
        ]);
        $device = $this->devices($domain)->where('d.device_uuid', $data['device_uuid'])->first();
        abort_unless($device, 404);

        $key = ['device_uuid' => $device->device_uuid, 'domain_uuid' => $domain];
        $releaseId = $data['release_id'] ?? null;
        if ($releaseId === null) {
            DB::table('phone_firmware_overrides')->where($key)->delete();
            return back()->with('firmware_status', 'Target version cleared.');
        }

        $phone = $this->phone($device);
        $release = FirmwareCatalog::visibleReleases($domain)->find($releaseId);
        if (!$release || !$this->compatible($phone, $release) ||
            !Storage::disk('local')->exists(FirmwareCatalog::artifact($release->sha256))
        ) {
            throw ValidationException::withMessages(['release_id' => 'Choose an available release for this phone model.']);
        }

        DB::table('phone_firmware_overrides')->upsert(
            [$key + ['model' => $phone['model'], 'release_id' => $release->id]],
            ['device_uuid'], ['domain_uuid', 'model', 'release_id']
        );

        if (!$data['update_now']) {
            return back()->with('firmware_status', 'Target saved. The phone will receive it on its next provisioning request.');
        }

        try {
            $status = app(WallpaperSyncService::class)->synchronize($device->device_uuid, $domain)['status'];
        } catch (\Throwable $e) {
            report($e);
            $status = 'failed';
        }

        $message = match ($status) {
            'queued' => 'Target saved and a provisioning request queued. Watch the reported version for confirmation.',
            'not_registered', 'no_line' => 'Target saved. The phone is unavailable for a remote request and will receive the target when it next provisions.',
            'ambiguous' => 'Target saved. Multiple registrations match this line, so the update request was skipped.',
            default => 'Target saved. A remote request could not be sent. Start provisioning from the phone.',
        };

        return back()->with('firmware_status', $message);
    }

    public function bulk(Request $request)
    {
        $domain = $this->domain($request);
        $data = $request->validate([
            'action' => 'required|in:configure,update,reboot',
            'device_uuids' => 'required|array|min:1',
            'device_uuids.*' => 'required|uuid|distinct',
            'release_id' => 'required_unless:action,reboot|nullable|integer',
        ]);

        $devices = $this->devices($domain)->whereIn('d.device_uuid', $data['device_uuids'])->get();
        abort_unless($devices->count() === count($data['device_uuids']), 404);

        $saved = 0;
        $incompatible = 0;
        $action = $data['action'];
        if ($action !== 'reboot') {
            $release = FirmwareCatalog::visibleReleases($domain)->find($data['release_id']);
            if (!$release || !Storage::disk('local')->exists(FirmwareCatalog::artifact($release->sha256))) {
                throw ValidationException::withMessages(['release_id' => 'Choose an available firmware release.']);
            }

            $assignments = $devices->map(fn ($device) => $this->phone($device))
                ->filter(fn ($phone) => $this->compatible($phone, $release))
                ->map(fn ($phone) => [
                    'device_uuid' => $phone['id'],
                    'domain_uuid' => $domain,
                    'model' => $phone['model'],
                    'release_id' => $release->id,
                ])->values();

            $saved = $assignments->count();
            $incompatible = $devices->count() - $saved;
            if (!$saved) {
                throw ValidationException::withMessages(['release_id' => 'The release does not match any selected device.']);
            }

            DB::transaction(function () use ($assignments) {
                foreach ($assignments->chunk(500) as $batch) {
                    DB::table('phone_firmware_overrides')->upsert(
                        $batch->all(), ['device_uuid'], ['domain_uuid', 'model', 'release_id']
                    );
                }
            });

            $deviceUuids = $assignments->pluck('device_uuid')->all();
        } else {
            $deviceUuids = $devices->pluck('device_uuid')->all();
        }

        $messages = [];
        if ($saved) {
            $messages[] = "Target saved for {$saved} " . Str::plural('device', $saved) . '.';
        }
        if ($incompatible) {
            $messages[] = "{$incompatible} incompatible " . Str::plural('device', $incompatible) . ' skipped.';
        }

        if ($action === 'configure') {
            $messages[] = 'The phones will receive the target when they next provision, such as at startup.';
        } else {
            try {
                $result = app(WallpaperSyncService::class)->dispatch(
                    $deviceUuids, $domain, $action === 'reboot' ? 'reboot' : 'provision'
                );
                $label = $action === 'reboot' ? 'Reboot' : 'Update';
                $messages[] = "{$label} requests queued for {$result['queued']} of " . count($deviceUuids) . ' devices.';
                foreach ([
                    'no_line' => 'no provisioned line',
                    'not_registered' => 'offline or unregistered',
                    'ambiguous' => 'ambiguous registration',
                    'unsupported' => 'unsupported remote action',
                ] as $key => $reason) {
                    if ($result[$key]) {
                        $messages[] = "{$result[$key]} skipped ({$reason}).";
                    }
                }
            } catch (\Throwable $e) {
                report($e);
                $messages[] = 'Remote requests could not be confirmed.';
            }
        }

        return back()->with('firmware_status', implode(' ', $messages));
    }

    public function download(string $sha256, string $filename)
    {
        abort_unless(DB::table('phone_firmware_releases')->where('sha256', $sha256)
            ->where('filename', $filename)->exists(), 404);

        $path = Storage::disk('local')->path(FirmwareCatalog::artifact($sha256));
        abort_unless(is_readable($path) && is_file($path), 404);

        return response()->download($path, $filename, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }
}
