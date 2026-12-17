<?php

// Build offline suggestions from GeoNames cities15000 + admin1CodesASCII exports.
// Input files are public geographic reference data, never member records.
$source = $argv[1] ?? __DIR__.'/../.tools/profile-geodata';
$normalize = fn (string $name): string => strtolower(preg_replace('/[^a-z0-9]/i', '', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name)));
$admins = [];
foreach (file($source.'/admin1CodesASCII.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    $row = explode("\t", $line);
    $admins[$row[0]] = $normalize($row[2]);
}
$countries = [];
$handle = fopen($source.'/cities15000.txt', 'r');
while (($line = fgets($handle)) !== false) {
    $row = explode("\t", $line);
    if (count($row) < 19 || ! preg_match('/^[A-Z]{2}$/D', $row[8])) {
        continue;
    }
    $country = $row[8];
    $region = $admins[$country.'.'.$row[10]] ?? '';
    $countries[$country]['all'][$row[1]] = true;
    $countries[$country]['regions'][$region][$row[1]] = true;
}
fclose($handle);
$target = __DIR__.'/../public/data/profile-cities';
if (! is_dir($target)) {
    mkdir($target, 0755, true);
}
foreach ($countries as $country => $data) {
    $result = ['all' => array_keys($data['all']), 'regions' => []];
    sort($result['all'], SORT_NATURAL | SORT_FLAG_CASE);
    foreach ($data['regions'] as $region => $names) {
        $result['regions'][$region] = array_keys($names);
        sort($result['regions'][$region], SORT_NATURAL | SORT_FLAG_CASE);
    }
    file_put_contents($target.'/'.$country.'.json', json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
}
echo count($countries)." country city suggestion files generated.\n";
