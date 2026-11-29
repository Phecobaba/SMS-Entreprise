<?php

namespace App\Modules\Results\Services;

class ResultScoreFormat
{
    public function display(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }
}
