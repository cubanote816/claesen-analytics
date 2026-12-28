<?php

namespace Modules\Magazijn\Tests;

use App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages\ListCandidates;
use App\Filament\Bertels\Magazijn\Resources\CandidateResource\Pages\ViewCandidate;
use App\Filament\Bertels\Magazijn\Resources\ProductSuggestionResource\Pages\ListProductSuggestions;
use App\Filament\Bertels\Magazijn\Resources\StockResource\Pages\ListStock;
use App\Filament\Bertels\Magazijn\Resources\StockResource\Pages\ViewStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Magazijn\Models\Candidate;
use Modules\Magazijn\Models\Product;
use Modules\Magazijn\Models\ProductSuggestion;
use Tests\TestCase;

/** MAG-30 S2–S5: a photo opens large (modal with the image and an "open in new tab" link) in Stock, Missing data, New products and the Stock product view. */
class PhotoLargeViewTest extends TestCase
{
    use RefreshDatabase;
    use SignsInToBertels;

    private User $office;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootMagazijnPanel();
        Storage::fake('public');
        $this->office = $this->signIn($this->officeUser(['name' => 'Lien Smet']));
    }

    private function photo(Product|Candidate $model, string $name = 'a.jpg'): string
    {
        return $model->addMedia(UploadedFile::fake()->image($name, 40, 40))->toMediaCollection('photos')->getUrl();
    }

    private function suggestion(Product $product): ProductSuggestion
    {
        return ProductSuggestion::create([
            'product_id' => $product->id, 'field' => 'barcode', 'value' => '4006381333931', 'source' => 'scan', 'status' => 'pending',
            'suggested_by' => $this->office->id, 'client_uuid' => (string) Str::uuid(),
        ]);
    }

    private function candidate(): Candidate
    {
        return Candidate::create(['description' => 'Spot buiten 20W zwart', 'status' => 'pending', 'reported_by' => $this->office->id, 'source' => 'app']);
    }

    /** The trigger of the large view, the large image and the "new tab" link, all for the same URL. */
    private function assertLargeView(Testable $page, string $url, int $times = 1): void
    {
        $html = $page->html();
        $this->assertSame($times, substr_count($html, 'bertels-photo-trigger'), 'one trigger per photo');
        $page->assertSeeHtml('<img src="'.$url.'" class="bertels-photo-large"');
        $this->assertMatchesRegularExpression('/<a[^>]*href="'.preg_quote($url, '/').'"[^>]*target="_blank"|<a[^>]*target="_blank"[^>]*href="'.preg_quote($url, '/').'"/', $html, 'the link opens the photo in a new tab');
        $page->assertSee('Open in new tab');
    }

    private function assertNoLargeView(Testable $page): void
    {
        $page->assertDontSeeHtml('bertels-photo-trigger')->assertDontSeeHtml('bertels-photo-large')->assertDontSee('Open in new tab');
    }

    // S3 — Stock list
    public function test_the_stock_thumbnail_opens_the_large_photo_and_a_row_without_photo_has_no_trigger(): void
    {
        $url = $this->photo($this->product('ARM-LED-400'));
        $this->assertLargeView(Livewire::test(ListStock::class), $url);

        Product::query()->where('reference', 'ARM-LED-400')->firstOrFail()->clearMediaCollection('photos');
        $this->assertNoLargeView(Livewire::test(ListStock::class));
    }

    public function test_the_stock_thumbnail_does_not_follow_the_row_link(): void
    {
        $this->photo($this->product('ARM-LED-400'));

        $column = Livewire::test(ListStock::class)->instance()->getTable()->getColumn('photo');
        $this->assertTrue($column->isClickDisabled());
    }

    // S3 — Missing data
    public function test_the_missing_data_thumbnail_opens_the_large_photo(): void
    {
        $url = $this->photo($this->product('ARM-LED-400'));
        $this->suggestion($this->product('ARM-LED-400'));
        $page = Livewire::test(ListProductSuggestions::class);
        $this->assertLargeView($page, $url);
        $this->assertTrue($page->instance()->getTable()->getColumn('photo')->isClickDisabled());
    }

    public function test_the_missing_data_row_without_photo_has_no_trigger(): void
    {
        $this->suggestion($this->product('GEREED-100'));

        $this->assertNoLargeView(Livewire::test(ListProductSuggestions::class));
    }

    // S3 — New products
    public function test_the_new_products_thumbnail_opens_the_large_photo_and_a_row_without_photo_has_none(): void
    {
        $candidate = $this->candidate();
        $this->assertNoLargeView(Livewire::test(ListCandidates::class));

        $url = $this->photo($candidate);
        $page = Livewire::test(ListCandidates::class);
        $this->assertLargeView($page, $url);
        $this->assertTrue($page->instance()->getTable()->getColumn('photo')->isClickDisabled());
    }

    public function test_every_photo_of_a_new_product_opens_its_own_image(): void
    {
        $candidate = $this->candidate();
        $first = $this->photo($candidate, 'one.jpg');
        $second = $this->photo($candidate, 'two.jpg');
        $this->assertNotSame($first, $second);

        $page = Livewire::test(ViewCandidate::class, ['record' => $candidate->getKey()]);
        $this->assertLargeView($page, $first, 2);
        $page->assertSeeHtml('<img src="'.$second.'" class="bertels-photo-large"');
        $this->assertMatchesRegularExpression('/href="'.preg_quote($second, '/').'"/', $page->html());
    }

    public function test_a_new_product_without_photos_has_no_trigger_in_its_view(): void
    {
        $this->assertNoLargeView(Livewire::test(ViewCandidate::class, ['record' => $this->candidate()->getKey()]));
    }

    // S3 — Stock product view
    public function test_the_stock_product_view_shows_the_latest_photo_large(): void
    {
        $product = $this->product('ARM-LED-400');
        $this->photo($product, 'old.jpg');
        $latest = $this->photo($product, 'new.jpg');

        $page = Livewire::test(ViewStock::class, ['record' => $product->getKey()]);
        $this->assertLargeView($page, $latest);
        $page->assertDontSeeHtml($product->getMedia('photos')->first()->getUrl());
    }

    public function test_the_stock_product_view_without_photo_has_no_trigger(): void
    {
        $this->assertNoLargeView(Livewire::test(ViewStock::class, ['record' => $this->product('GEREED-100')->getKey()]));
    }

    // S2 — the link is translated
    public function test_the_new_tab_link_is_translated(): void
    {
        $this->photo($this->product('ARM-LED-400'));
        app()->setLocale('nl');

        Livewire::test(ListStock::class)->assertSee('Openen in nieuw tabblad')->assertDontSee('Open in new tab');
    }
}
