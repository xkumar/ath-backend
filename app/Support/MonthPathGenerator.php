<?php

namespace App\Support;

use Awcodes\Curator\PathGenerators\Contracts\PathGenerator;

/** Files uploaded in the admin go into a folder for the year and month: 2026/11/photo.jpg. */
class MonthPathGenerator implements PathGenerator
{
    public function getPath(?string $baseDir = null): string
    {
        $folder = now()->format('Y/m');

        return in_array($baseDir, [null, '', '0'], true) ? $folder : trim($baseDir, '/').'/'.$folder;
    }
}
