<?php

$dir = dirname(__DIR__).'/lang/translations';

foreach (glob($dir.'/*.json') ?: [] as $file) {
    $name = basename($file);
    if (str_starts_with($name, '_')) {
        continue;
    }
    $data = json_decode((string) file_get_contents($file), true);
    $englishSame = 0;
    $placeholderSame = 0;
    foreach ($data as $en => $tr) {
        preg_match_all('/:[a-z_]+/', (string) $en, $a);
        preg_match_all('/:[a-z_]+/', (string) $tr, $b);
        $left = array_values(array_unique($a[0]));
        $right = array_values(array_unique($b[0]));
        sort($left);
        sort($right);
        if ($left !== $right) {
            echo "$name MISMATCH\n  EN: $en\n  TR: $tr\n";
        }
        if ($en === $tr) {
            $englishSame++;
            if ($left !== []) {
                $placeholderSame++;
            }
        }
    }
    echo "$name identical=$englishSame placeholder-identical=$placeholderSame\n";
}
