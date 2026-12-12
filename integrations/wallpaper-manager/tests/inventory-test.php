<?php

require __DIR__ .
    '/../app/Services/Wallpaper/InventoryService.php';

require '/var/www/fspbx/vendor/autoload.php';

$app = require '/var/www/fspbx/bootstrap/app.php';

$app->make(
    Illuminate\Contracts\Console\Kernel::class
)->bootstrap();

use App\Services\Wallpaper\InventoryService;
use Illuminate\Support\Facades\DB;

$profiles = require __DIR__ .
    '/../config/phone-display-profiles.php';

$service = new InventoryService($profiles);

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

$domain = $argv[1] ?? null;

if ($domain !== null) {
    $query->where('d.domain_uuid', $domain);
}

$result = $service->summarize(
    $query->get()
);

echo json_encode(
    $result,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
);

echo PHP_EOL;
