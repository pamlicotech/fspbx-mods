<?php

namespace App\Http\Controllers;

use App\Models\Wallpaper\WallpaperLibrary;
use App\Services\Wallpaper\ImageService;
use App\Services\Wallpaper\InventoryService;
use App\Services\Wallpaper\WallpaperService;
use App\Services\Wallpaper\WallpaperDefaultService;
use App\Services\Wallpaper\WallpaperUsageService;
use App\Services\Auth\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WallpaperManagerController extends Controller
{
    private function scope(Request $request): ?string
    {
        $user = $request->user();
        $permissions = app(PermissionService::class);

        abort_unless(
            $user &&
            $permissions->userHasPermission(
                $user,
                'domain_all',
                (string) $user->domain_uuid
            ),
            403
        );

        $scope = $request->validate([
            'scope' => 'nullable|in:domain,global',
        ])['scope'] ?? 'domain';

        if ($scope === 'global') {
            return null;
        }

        $domain = (string) session('domain_uuid');

        abort_unless(
            Str::isUuid($domain) &&
            $permissions->userCanAccessDomain(
                $user, $domain
            ),
            403
        );

        return $domain;
    }

    private function libraries(?string $domain)
    {
        $query = WallpaperLibrary::query();

        return $domain === null
            ? $query->whereNull('domain_uuid')
            : $query->where('domain_uuid', $domain);
    }

    private function service(): WallpaperService
    {
        return new WallpaperService(
            new ImageService(),
            public_path()
        );
    }

    private function inventory(?string $domain): array
    {
        $query = DB::table('v_devices as d')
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
            ->select(
                'd.device_vendor',
                'd.device_model',
                'a.model_override',
                'd.device_provisioned_agent',
                'p.name as template_name'
            );

        if ($domain !== null) {
            $query->where('d.domain_uuid', $domain);
        }

        $scanner = new InventoryService(
            config('phone-display-profiles', [])
        );

        return $scanner->summarize($query->get());
    }

    public function index(Request $request)
    {
        $domain = $this->scope($request);
        $scope = $domain === null ? 'global' : 'domain';

        $data = $request->validate([
            'library' => 'nullable|uuid',
        ]);

        $libraries = $this->libraries($domain)
            ->orderBy('name')
            ->get();

        $library = isset($data['library'])
            ? $this->libraries($domain)
                ->whereKey($data['library'])
                ->firstOrFail()
            : $libraries->first();

        $inventory = $this->inventory($domain);

        // FSPBX_WALLPAPER_USAGE_V1
        $usage = $library
            ? app(WallpaperUsageService::class)->summarize($library)
            : null;

        $variants = $library
            ? $library->variants()->get()
            : collect();

        $sizes = $inventory['resolutions'];

        foreach ($variants as $variant) {
            $key = $variant->width . 'x' .
                $variant->height;

            if (!isset($sizes[$key])) {
                $sizes[$key] = [
                    'width' => $variant->width,
                    'height' => $variant->height,
                    'quantity' => 0,
                ];
            }
        }

        uasort($sizes, fn ($a, $b) =>
            ($a['width'] * $a['height']) <=>
            ($b['width'] * $b['height'])
        );

        // FSPBX_WALLPAPER_NATIVE_UI_V1
        if (!$request->boolean('legacy')) {
            $service = $this->service();
            $baseUrl = config('app.url');

            $variantMap = $variants->keyBy(
                fn ($v) => $v->width . 'x' . $v->height
            );

            $nativeSizes = [];

            foreach ($sizes as $key => $size) {
                $variant = $variantMap->get($key);
                $path = $variant?->activePath();

                $nativeSizes[] = [
                    'key' => $key,
                    'width' => $size['width'],
                    'height' => $size['height'],
                    'quantity' => $size['quantity'],
                    'assigned_quantity' =>
                        $usage['resolutions'][$key]['quantity'] ?? 0,
                    'has_variant' => $variant !== null,
                    'custom_enabled' =>
                        (bool) $variant?->custom_enabled,
                    'has_custom' =>
                        !empty($variant?->custom_path),
                    'url' => $path
                        ? $service->publicUrl($path, $baseUrl)
                        : null,
                ];
            }

            return \Inertia\Inertia::render(
                'WallpaperManager',
                [
                    'scope' => $scope,
                    'domainName' => $domain === null
                        ? 'Global Wallpapers'
                        : session('domain_name'),
                    'libraries' => $libraries,
                    'library' => $library,
                    'inventory' => $inventory,
                    'usage' => $usage,
                    'defaultSettings' => app(
                        WallpaperDefaultService::class
                    )->getDefault($domain),
                    'globalDefault' => app(
                        WallpaperDefaultService::class
                    )->getDefault(null),
                    'sizes' => $nativeSizes,
                    'masterUrl' => $library?->master_path
                        ? $service->publicUrl(
                            $library->master_path,
                            $baseUrl
                        )
                        : null,
                    'indexUrl' => route(
                        'wallpaper-manager.index'
                    ),
                    'actionUrl' => route(
                        'wallpaper-manager.action',
                        ['native' => 1]
                    ),
                    'status' => session('status'),
                ]
            );
        }
        // FSPBX_WALLPAPER_NATIVE_UI_V1_END

        return view('wallpaper-manager.index', [
            'scope' => $scope,
            'domainName' => $domain === null
                ? 'Global Wallpapers'
                : session('domain_name'),
            'libraries' => $libraries,
            'library' => $library,
            'inventory' => $inventory,
            'sizes' => $sizes,
            'variants' => $variants->keyBy(
                fn ($v) => $v->width . 'x' .
                    $v->height
            ),
            'service' => $this->service(),
            'baseUrl' => config('app.url'),
        ]);
    }

    public function action(Request $request)
    {
        $domain = $this->scope($request);
        $scope = $domain === null ? 'global' : 'domain';

        $data = $request->validate([
            'action' => 'required|in:create,master,generate,generate_all,custom,revert,restore,resize_mode,delete_size,set_default',
            'library' => 'nullable|uuid',
        ]);

        // FSPBX_WALLPAPER_DEFAULT_SETTINGS_V1
        if ($data['action'] === 'set_default') {
            $input = $request->validate([
                'default_mode' =>
                    $domain === null
                        ? 'required|in:library,unmanaged'
                        : 'required|in:inherit,library,unmanaged',

                'default_library_uuid' =>
                    'nullable|required_if:default_mode,library|uuid',
            ]);

            try {
                $uuid = null;

                if ($input['default_mode'] === 'library') {
                    $selected = $this->libraries($domain)
                        ->whereKey($input['default_library_uuid'])
                        ->firstOrFail();

                    abort_unless(
                        $selected->master_path,
                        422,
                        'The selected library requires a master image.'
                    );

                    $this->service()->generateRequired(
                        $selected,
                        $this->inventory($domain)
                    );

                    $uuid = $selected->library_uuid;
                }

                app(
                    WallpaperDefaultService::class
                )->setDefault(
                    $domain,
                    $input['default_mode'],
                    $uuid
                );

            } catch (\Throwable $e) {
                report($e);

                return back()->withErrors([
                    'wallpaper' =>
                        'Unable to save default wallpaper. Verify the selected library and image files.',
                ]);
            }

            return redirect()->route(
                'wallpaper-manager.index',
                [
                    'scope' => $scope,
                    'library' => $data['library'] ?? null,
                    'native' => 1,
                ]
            )->with(
                'status',
                'Default wallpaper saved. No synchronization requests were sent.'
            );
        }
        // FSPBX_WALLPAPER_DEFAULT_SETTINGS_V1_END

        if ($data['action'] === 'create') {
            $input = $request->validate([
                'name' => 'required|string|max:150',
            ]);

            $library = WallpaperLibrary::create([
                'domain_uuid' => $domain,
                'name' => $input['name'],
                'resize_mode' => 'fit',
                'enabled' => false,
            ]);

            return redirect()->route(
                'wallpaper-manager.index',
                [
                    'scope' => $scope,
                    'library' => $library->library_uuid,
                'native' => $request->boolean('native') ? 1 : null,
                ]
            )->with('status', 'Wallpaper library created.');
        }

        abort_unless(!empty($data['library']), 422);

        $library = $this->libraries($domain)
            ->whereKey($data['library'])
            ->firstOrFail();

        $service = $this->service();

        if (in_array(
            $data['action'],
            ['generate', 'custom', 'revert', 'restore', 'delete_size'],
            true
        )) {
            $size = $request->validate([
                'width' => 'required|integer|min:1|max:4096',
                'height' => 'required|integer|min:1|max:4096',
            ]);

            $width = (int) $size['width'];
            $height = (int) $size['height'];
        }

        if (in_array(
            $data['action'],
            ['master', 'custom'],
            true
        )) {
            $request->validate([
                'image' => 'required|file|image|mimes:png,jpg,jpeg|max:20480',
            ]);

            $source = $request
                ->file('image')
                ->getRealPath();
        }

        $message = 'Wallpaper updated successfully.';

        try {
            switch ($data['action']) {
                case 'master':
                    $library = $service->setMaster(
                        $library, $source
                    );

                    try {
                        $service->generateRequired(
                            $library,
                            $this->inventory($domain)
                        );

                        $message =
                            'Master uploaded and required sizes generated.';
                    } catch (\Throwable $e) {
                        report($e);

                        $message =
                            'Master saved, but some sizes could not be generated. Review the application log.';
                    }
                    break;

                case 'generate':
                    $service->ensureSize(
                        $library, $width, $height
                    );
                    break;

                case 'generate_all':
                    $service->generateRequired(
                        $library,
                        $this->inventory($domain),
                        true
                    );

                    $message =
                        'Required sizes regenerated. Custom images protected.';
                    break;

                case 'custom':
                    $service->setCustom(
                        $library,
                        $width,
                        $height,
                        $source
                    );

                    $message =
                        'Protected custom wallpaper saved.';
                    break;

                case 'revert':
                    $service->revert(
                        $library, $width, $height
                    );

                    $message =
                        'Wallpaper reverted to current master.';
                    break;

                case 'restore':
                    $service->restoreCustom(
                        $library, $width, $height
                    );

                    $message =
                        'Previous custom wallpaper restored.';
                    break;

                case 'delete_size':
                    $usage = app(
                        WallpaperUsageService::class
                    )->summarize($library);

                    $key = $width . 'x' . $height;

                    $quantity = (int) (
                        $usage['resolutions'][$key]['quantity']
                        ?? 0
                    );

                    if ($quantity > 0) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'wallpaper' =>
                                "Cannot delete this resolution. It is assigned to {$quantity} configured phones.",
                        ]);
                    }

                    $deleted = $service->deleteSize(
                        $library, $width, $height
                    );

                    $message = $deleted
                        ? 'Resolution deleted. Existing image URLs preserved.'
                        : 'Resolution does not exist.';

                    break;

                case 'resize_mode':
                    $mode = $request->validate([
                        'resize_mode' =>
                            'required|in:fit,crop,stretch',
                    ]);

                    $library->update($mode);

                    $message =
                        'Resize mode updated. Generate required sizes to apply.';
                    break;
            }
        } catch (
            \Illuminate\Validation\ValidationException $e
        ) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors([
                'wallpaper' =>
                    'Wallpaper operation failed. Check the image dimensions and application log.',
            ]);
        }

        return redirect()->route(
            'wallpaper-manager.index',
            [
                'scope' => $scope,
                'library' => $library->library_uuid,
                'native' => $request->boolean('native') ? 1 : null,
            ]
        )->with('status', $message);
    }
}
