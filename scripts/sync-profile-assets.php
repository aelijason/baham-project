<?php

use App\Modules\Profiles\ProfileFields;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$directory = resource_path('profile-icons');
if (! is_dir($directory)) {
    mkdir($directory, 0755, true);
}
$icons = ['arrow-left', 'arrow-right', 'check', 'chevron-down', 'camera', 'crop', 'star', 'trash-2', 'eye', 'shield-check', 'monitor-smartphone', 'download', 'user-minus', 'key-round'];
foreach (ProfileFields::sections() as $section => [$label, $icon]) {
    $icons[] = $icon;
    foreach (ProfileFields::fields($section) as $field) {
        $icons[] = $field['icon'];
    }
}
foreach (array_unique($icons) as $icon) {
    $source = base_path('node_modules/lucide-static/icons/'.$icon.'.svg');
    if (! is_file($source)) {
        throw new RuntimeException('Missing icon '.$icon);
    }
    copy($source, $directory.'/'.$icon.'.svg');
}
copy(base_path('node_modules/country-region-data/LICENSE.txt'), public_path('licenses/country-region-data.txt'));
if (! is_dir(public_path('data'))) {
    mkdir(public_path('data'), 0755, true);
}
copy(resource_path('data/profile-geography.json'), public_path('data/profile-geography.json'));
echo "Profile icons and geographic data synchronized.\n";
