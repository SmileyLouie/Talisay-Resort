<?php

namespace Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class PagerViewTest extends TestCase
{
    public function test_lists_show_one_compact_pager(): void
    {
        $html = (string) (new LengthAwarePaginator(range(1, 15), 23, 15, 1, ['path' => '/bookings']))->links();

        $this->assertStringContainsString('rp-pager', $html);
        $this->assertSame(1, substr_count($html, 'Showing'));
        $this->assertSame(1, substr_count($html, '>Next'));
        $this->assertStringContainsString('/bookings?page=2', $html);
        $this->assertStringNotContainsString('sm:hidden', $html);
    }

    public function test_a_single_page_shows_no_pager(): void
    {
        $this->assertSame('', trim((string) (new LengthAwarePaginator(range(1, 5), 5, 15, 1))->links()));
    }
}
