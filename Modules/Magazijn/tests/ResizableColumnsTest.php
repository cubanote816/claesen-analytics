<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Pages\CafcaSyncPage;
use App\Filament\Bertels\Magazijn\Pages\ZonesPage;
use App\Filament\Bertels\Magazijn\Resources\ArchiveResource\Pages\ListArchive;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages\ListCandidates;
use App\Filament\Bertels\Magazijn\Resources\ProductSuggestionResource\Pages\ListProductSuggestions;
use App\Filament\Bertels\Magazijn\Resources\StockResource\Pages\ListStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * MAG-25 S6: every table of the B1 pattern carries the marker the column resizer looks for (the script itself is one
 * plain <style>+<script> view hooked in the Bertels panel only; see BertelsSidebarTest for its scope).
 */
class ResizableColumnsTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        $this->signIn($this->officeUser(['name' => 'Lien Smet']));
    }

    /** @return array<string, array{class-string, string}> */
    public static function tables(): array
    {
        return [
            'new products' => [ListCandidates::class, 'products'],
            'stock' => [ListStock::class, 'stock'],
            'archive' => [ListArchive::class, 'archive'],
            'replenishments' => [ListProductSuggestions::class, 'suggestions'],
            'cafca sync' => [CafcaSyncPage::class, 'sync'],
            'zones' => [ZonesPage::class, 'zones'],
        ];
    }

    #[DataProvider('tables')]
    public function test_each_bertels_table_carries_the_resize_marker_with_its_name(string $page, string $name): void
    {
        Livewire::test($page)->assertSeeHtml('data-bertels-resize="'.$name.'"');
    }

    public function test_the_resizer_is_in_the_page_of_a_bertels_table(): void
    {
        $html = $this->get('/bertels/magazijn-stock')->assertOk()->getContent();

        $this->assertSame(1, preg_match_all('/<style id="bertels-resizable-columns">/', $html));
        $this->assertSame(1, preg_match_all('/<script id="bertels-resizable-columns-script"/', $html));
        $this->assertStringContainsString('data-bertels-resize="stock"', $html);
    }
}
