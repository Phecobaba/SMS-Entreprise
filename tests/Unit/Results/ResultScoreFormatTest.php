<?php

namespace Tests\Unit\Results;

use App\Modules\Results\Services\ResultScoreFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ResultScoreFormatTest extends TestCase
{
    #[DataProvider('scores')]
    public function test_scores_show_without_trailing_zeroes(int|float|string $value, string $expected): void
    {
        $this->assertSame($expected, (new ResultScoreFormat)->display($value));
    }

    public static function scores(): array
    {
        return [[8, '8'], [8.0, '8'], ['8.50', '8.5'], [7.5, '7.5']];
    }
}
