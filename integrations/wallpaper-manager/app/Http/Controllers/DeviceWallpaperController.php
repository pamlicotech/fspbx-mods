<?php

namespace App\Http\Controllers;

use App\Models\Wallpaper\WallpaperLibrary;
use App\Services\Wallpaper\ImageService;
use App\Services\Wallpaper\InventoryService;
use App\Services\Wallpaper\WallpaperDefaultService;
use App\Services\Wallpaper\WallpaperService;
use App\Services\Auth\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DeviceWallpaperController extends Controller
{
    private function device(
        Request $request,
        string $deviceUuid
    ): object {
        abort_unless(Str::isUuid($deviceUuid), 404);

        $user = $request->user();
        $permissions = app(PermissionService::class);

        abort_unless(
            $user &&
            $permissions->userHasPermission(
                $user,
                'domain_all',
                (string) $user->domain_uuid
            ) &&
            userCheckPermission('device_edit'),
            403
        );

        $device = DB::table('v_devices as d')
            ->leftJoin(
                'provisioning_templates as p',
                'd.device_template_uuid',
                '=',
                'p.template_uuid'
            )
            ->leftJoin('wallpaper_device_assignments as a', function ($join) {
                $join->on('a.device_uuid', '=', 'd.device_uuid')
                    ->on('a.domain_uuid', '=', 'd.domain_uuid');
            })
            ->where('d.device_uuid', $deviceUuid)
            ->select(
                'd.device_uuid',
                'd.domain_uuid',
                'd.device_vendor',
                'd.device_model',
                'a.model_override',
                'd.device_provisioned_agent',
                'p.name as template_name'
            )
            ->first();

        abort_unless($device, 404);

        abort_unless(
            Str::isUuid((string) $device->domain_uuid)
            && $permissions->userCanAccessDomain(
                $user,
                (string) $device->domain_uuid
            ),
            403
        );

        return $device;
    }

    private function inventory(): InventoryService
    {
        return new InventoryService(
            config('phone-display-profiles', [])
        );
    }

    private function libraries(object $device)
    {
        return WallpaperLibrary::query()
            ->where(function ($query) use ($device) {
                $query->whereNull('domain_uuid')
                    ->orWhere(
                        'domain_uuid',
                        $device->domain_uuid
                    );
            });
    }

    private function service(): WallpaperService
    {
        return new WallpaperService(
            new ImageService(),
            public_path()
        );
    }

    public function show(
        Request $request,
        string $deviceUuid
    ) {
        $device = $this->device(
            $request, $deviceUuid
        );

        $inventory = $this->inventory();
        $info = $inventory->identify((array) $device);

        $resolution = $info['resolution'];

        $assignment = DB::table(
            'wallpaper_device_assignments'
        )
            ->where('device_uuid', $deviceUuid)
            ->where('domain_uuid', $device->domain_uuid)
            ->first();

        $service = $this->service();

        $libraries = $this->libraries($device)
            ->orderBy('name')
            ->get()
            ->map(function ($library) use (
                $resolution,
                $service
            ) {
                $variant = $resolution
                    ? $library->variants()
                        ->where('width', $resolution[0])
                        ->where('height', $resolution[1])
                        ->first()
                    : null;

                $path = $variant?->activePath();

                return [
                    'library_uuid' =>
                        $library->library_uuid,
                    'name' => $library->name,
                    'scope' => $library->domain_uuid
                        ? 'customer'
                        : 'global',
                    'ready' => $path &&
                        is_readable(public_path($path)),
                    'has_master' =>
                        (bool) $library->master_path,
                    'master_preview' => $library->master_path
                        ? $service->publicUrl(
                            $library->master_path,
                            config('app.url')
                        )
                        : null,
                    'preview' => $path
                        ? $service->publicUrl(
                            $path,
                            config('app.url')
                        )
                        : null,
                ];
            })
            ->values();

        // FSPBX_WALLPAPER_DEVICE_PREVIEW_V1
        $defaults = app(
            WallpaperDefaultService::class
        );

        $customer = $defaults->getDefault(
            (string) $device->domain_uuid
        );

        $inherited = $customer['mode'] === 'inherit'
            ? $defaults->getDefault(null)
            : $customer;

        $inheritedLibrary = $inherited['mode'] === 'library'
            ? $libraries->firstWhere(
                'library_uuid',
                $inherited['library_uuid']
            )
            : null;

        $inheritedPreview = [
            'source' => $inheritedLibrary
                ? ($customer['mode'] === 'inherit'
                    ? 'Global default'
                    : 'Customer default')
                : 'No managed default',
            'library' => $inheritedLibrary,
        ];
        // FSPBX_WALLPAPER_DEVICE_PREVIEW_V1_END

        return response()->json([
            'inherited_preview' => $inheritedPreview,
            'device_uuid' => $deviceUuid,
            'phone' => $info,
            'automatic_phone' => $inventory->identify(array_replace(
                (array) $device,
                ['model_override' => null]
            )),
            'display_models' => (object) $inventory->modelsForVendor(
                (string) $device->device_vendor
            ),
            'libraries' => $libraries,
            'assignment' => [
                'model_override' => $device->model_override,
                'mode' => $assignment?->mode
                    ?? 'inherit',
                'library_uuid' =>
                    $assignment?->library_uuid,
            ],
            'provisioning_enabled' => false,
        ]);
    }

    public function save(
        Request $request,
        string $deviceUuid
    ) {
        $device = $this->device(
            $request, $deviceUuid
        );

        $inventory = $this->inventory();
        $models = $inventory->modelsForVendor((string) $device->device_vendor);

        $data = $request->validate([
            'model_override' => ['nullable', 'string', Rule::in(array_keys($models))],
            'mode' => 'required|in:inherit,library,unmanaged',
            'library_uuid' =>
                'nullable|required_if:mode,library|uuid',
        ]);

        $modelOverride = array_key_exists('model_override', $data)
            ? $data['model_override']
            : $device->model_override;
        $info = $inventory->identify(array_replace(
            (array) $device,
            ['model_override' => $modelOverride]
        ));

        $libraryUuid = null;
        $library = null;

        if ($data['mode'] === 'library') {
            abort_unless(
                $info['status'] === 'identified',
                422,
                'Telephone display resolution is unknown.'
            );

            $library = $this->libraries($device)
                ->whereKey($data['library_uuid'])
                ->firstOrFail();

            $libraryUuid = $library->library_uuid;
        } elseif ($data['mode'] === 'inherit' &&
            ($modelOverride !== null || $device->model_override !== null)
        ) {
            $library = app(WallpaperDefaultService::class)
                ->resolveInherited((string) $device->domain_uuid)['library'];
        }

        if ($library && $info['status'] === 'identified') {
            [$width, $height] = $info['resolution'];

            try {
                $this->service()->ensureSize(
                    $library,
                    $width,
                    $height
                );
            } catch (\Throwable $e) {
                report($e);

                abort(
                    422,
                    'Unable to generate wallpaper. Check the selected library.'
                );
            }
        }

        DB::transaction(function () use (
            $device,
            $deviceUuid,
            $data,
            $modelOverride,
            $libraryUuid
        ) {
            $current = DB::table('v_devices')
                ->where('device_uuid', $deviceUuid)
                ->lockForUpdate()
                ->first();

            abort_unless(
                $current &&
                (string) $current->domain_uuid ===
                (string) $device->domain_uuid &&
                $current->device_vendor === $device->device_vendor,
                409,
                'Device account or vendor changed. Reload the editor.'
            );

            $existing = DB::table(
                'wallpaper_device_assignments'
            )
                ->where('device_uuid', $deviceUuid)
                ->first();

            DB::table(
                'wallpaper_device_assignments'
            )->updateOrInsert(
                ['device_uuid' => $deviceUuid],
                [
                    'domain_uuid' => $device->domain_uuid,
                    'library_uuid' => $libraryUuid,
                    'mode' => $data['mode'],
                    'model_override' => $modelOverride,
                    'created_at' =>
                        $existing?->created_at ?? now(),
                    'updated_at' => now(),
                ]
            );
        });

        // FSPBX_WALLPAPER_AUTO_SYNC_V1
        // The assignment has already been committed.
        try {
            $sync = app(
                \App\Services\Wallpaper\WallpaperSyncService::class
            )->synchronize(
                $deviceUuid,
                (string) $device->domain_uuid
            );
        } catch (\Throwable $e) {
            report($e);

            $sync = [
                'status' => 'failed',
                'queued' => 0,
            ];
        }

        $result = $this->show(
            $request,
            $deviceUuid
        )->getData(true);

        $result['sync'] = $sync;

        return response()->json($result);
        // FSPBX_WALLPAPER_AUTO_SYNC_V1_END
    }
}
