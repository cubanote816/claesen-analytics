<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Intelligence\Filament\Pages\AiUsageCostsPage;
use Modules\Intelligence\Models\AiCreditTopup;
use Modules\Intelligence\Models\AiExchangeRate;
use Modules\Intelligence\Models\AiModelPrice;
use Modules\Intelligence\Models\AiProviderBudget;
use Modules\Intelligence\Models\AiUsageEvent;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * CLA-741: management actions (super_admin only): valid input writes exactly one row, every invalid
 * case leaves the table unchanged and shows its error, a forged call writes nothing.
 */
final class AiUsageCostsActionsTest extends AiUsageCostsTestCase
{
    /** @return array<string, mixed> */
    private function topup(array $override = []): array
    {
        return array_merge([
            'provider' => 'anthropic', 'amount' => '50.00', 'currency' => 'USD',
            'purchased_at' => '2026-11-20', 'expires_at' => '2027-11-20', 'note' => 'Invoice 42',
        ], $override);
    }

    private function page(): Testable
    {
        $this->actAs('super_admin');

        return Livewire::test(AiUsageCostsPage::class);
    }

    // --- top-up -------------------------------------------------------------------------

    public function test_add_topup_creates_one_row_with_created_by(): void
    {
        $page = $this->page();

        $page->callAction('add_topup', $this->topup())->assertHasNoActionErrors();

        $row = AiCreditTopup::query()->sole();
        $this->assertSame('anthropic', $row->provider);
        $this->assertSame('50.00', $row->amount);
        $this->assertSame('USD', $row->currency);
        $this->assertSame('2026-11-20', $row->purchased_at->toDateString());
        $this->assertSame('2027-11-20', $row->expires_at->toDateString());
        $this->assertSame('Invoice 42', $row->note);
        $this->assertSame(auth()->id(), $row->created_by);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidTopups(): iterable
    {
        yield 'zero amount' => [['amount' => '0'], 'amount'];
        yield 'negative amount' => [['amount' => '-5'], 'amount'];
        yield 'missing amount' => [['amount' => null], 'amount'];
        yield 'bad currency' => [['currency' => 'GBP'], 'currency'];
        yield 'bad provider' => [['provider' => 'mistral'], 'provider'];
        yield 'expires before purchase' => [['expires_at' => '2026-11-01'], 'expires_at'];
        yield 'future purchase' => [['purchased_at' => '2026-12-31', 'expires_at' => null], 'purchased_at'];
    }

    #[DataProvider('invalidTopups')]
    public function test_add_topup_rejects_invalid_input(array $override, string $field): void
    {
        $this->page()
            ->callAction('add_topup', $this->topup($override))
            ->assertHasActionErrors([$field]);

        $this->assertSame(0, AiCreditTopup::query()->count());
    }

    public function test_topup_may_have_no_expiry_and_may_be_purchased_today(): void
    {
        $this->page()
            ->callAction('add_topup', $this->topup(['purchased_at' => '2026-11-27', 'expires_at' => null, 'note' => null, 'provider' => 'gemini', 'currency' => 'EUR']))
            ->assertHasNoActionErrors();

        $this->assertSame(1, AiCreditTopup::query()->count());
    }

    public function test_delete_topup_asks_for_confirmation_and_removes_only_that_row(): void
    {
        $keep = AiCreditTopup::query()->create($this->topup());
        $gone = AiCreditTopup::query()->create($this->topup(['amount' => '9.00']));
        $page = $this->page();

        $page->mountAction('deleteTopup', ['id' => $gone->id])
            ->assertActionMounted('deleteTopup');
        $this->assertSame(2, AiCreditTopup::query()->count()); // nothing deleted before confirming

        $page->callMountedAction();

        $this->assertSame([$keep->id], AiCreditTopup::query()->pluck('id')->all());
    }

    // --- budget -------------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function budget(array $override = []): array
    {
        return array_merge(['provider' => 'gemini', 'monthly_amount' => '100.00', 'currency' => 'EUR', 'effective_from' => '2026-11-01'], $override);
    }

    public function test_set_budget_creates_one_row(): void
    {
        $this->page()->callAction('set_budget', $this->budget())->assertHasNoActionErrors();

        $this->assertSame('100.00', AiProviderBudget::query()->sole()->monthly_amount);
    }

    public function test_set_budget_replaces_only_the_same_provider_and_date(): void
    {
        $page = $this->page();
        $page->callAction('set_budget', $this->budget());
        $page->callAction('set_budget', $this->budget(['monthly_amount' => '150.00']));          // same key: replaced
        $page->callAction('set_budget', $this->budget(['effective_from' => '2026-12-01']));      // other date: new row
        $page->callAction('set_budget', $this->budget(['provider' => 'openai']));                // other provider: new row

        $this->assertSame(3, AiProviderBudget::query()->count());
        $this->assertSame('150.00', AiProviderBudget::query()->where('provider', 'gemini')->whereDate('effective_from', '2026-11-01')->sole()->monthly_amount);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidBudgets(): iterable
    {
        yield 'zero' => [['monthly_amount' => '0'], 'monthly_amount'];
        yield 'negative' => [['monthly_amount' => '-1'], 'monthly_amount'];
        yield 'bad currency' => [['currency' => 'JPY'], 'currency'];
        yield 'no date' => [['effective_from' => null], 'effective_from'];
    }

    #[DataProvider('invalidBudgets')]
    public function test_set_budget_rejects_invalid_input(array $override, string $field): void
    {
        $this->page()->callAction('set_budget', $this->budget($override))->assertHasActionErrors([$field]);

        $this->assertSame(0, AiProviderBudget::query()->count());
    }

    public function test_delete_budget_removes_the_row(): void
    {
        $row = AiProviderBudget::query()->create($this->budget());

        $this->page()->callAction('deleteBudget', arguments: ['id' => $row->id]);

        $this->assertSame(0, AiProviderBudget::query()->count());
    }

    // --- exchange rate ------------------------------------------------------------------

    public function test_add_rate_creates_one_eur_usd_row(): void
    {
        $this->page()
            ->callAction('add_rate', ['rate' => '1.0957', 'effective_from' => '2026-11-27', 'source' => 'ECB'])
            ->assertHasNoActionErrors();

        $row = AiExchangeRate::query()->where('source', 'ECB')->sole();
        $this->assertSame('EUR', $row->base);
        $this->assertSame('USD', $row->quote);
        $this->assertSame('1.095700', $row->rate);
        $this->assertSame(2, AiExchangeRate::query()->count());
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidRates(): iterable
    {
        yield 'zero' => [['rate' => '0'], 'rate'];
        yield 'negative' => [['rate' => '-1.1'], 'rate'];
        yield 'no source' => [['source' => ''], 'source'];
        yield 'no date' => [['effective_from' => null], 'effective_from'];
        yield 'date already used' => [['effective_from' => '2026-01-01'], 'effective_from'];
    }

    #[DataProvider('invalidRates')]
    public function test_add_rate_rejects_invalid_input(array $override, string $field): void
    {
        $this->page()
            ->callAction('add_rate', array_merge(['rate' => '1.1', 'effective_from' => '2026-11-27', 'source' => 'ECB'], $override))
            ->assertHasActionErrors([$field]);

        $this->assertSame(1, AiExchangeRate::query()->count()); // only the seeded one
    }

    // --- model price --------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function price(array $override = []): array
    {
        return array_merge([
            'provider' => 'anthropic', 'model' => 'new-model-x', 'input_per_mtok' => '3', 'output_per_mtok' => '15',
            'cached_input_per_mtok' => '0.3', 'cache_write_per_mtok' => null,
            'effective_from' => '2026-01-01', 'source' => 'https://example.test/pricing', 'reprice' => false,
        ], $override);
    }

    public function test_add_price_creates_one_row_and_does_not_reprice_by_default(): void
    {
        $event = $this->usage('anthropic', null, model: 'new-model-x');
        $event->forceFill(['input_tokens' => 1_000_000, 'output_tokens' => 0])->save();

        $this->page()->callAction('add_price', $this->price())->assertHasNoActionErrors();

        $row = AiModelPrice::query()->where('model', 'new-model-x')->sole();
        $this->assertSame('3.000000', $row->input_per_mtok);
        $this->assertSame('0.300000', $row->cached_input_per_mtok);
        $this->assertNull($row->cache_write_per_mtok);
        $this->assertSame('USD', $row->currency);
        $this->assertNull($event->fresh()->estimated_cost);
    }

    public function test_add_price_with_the_checkbox_fills_the_costs_of_unpriced_rows(): void
    {
        $unpriced = $this->usage('anthropic', null, model: 'new-model-x');
        $unpriced->forceFill(['input_tokens' => 1_000_000, 'output_tokens' => 0])->save();
        $priced = $this->usage('anthropic', '9.000000', model: 'new-model-x');

        $this->page()->callAction('add_price', $this->price(['reprice' => true]))->assertHasNoActionErrors();

        $this->assertSame('3.000000', $unpriced->fresh()->estimated_cost);
        $this->assertSame('9.000000', $priced->fresh()->estimated_cost); // without --all, priced rows stay
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidPrices(): iterable
    {
        yield 'no model' => [['model' => ''], 'model'];
        yield 'no input price' => [['input_per_mtok' => null], 'input_per_mtok'];
        yield 'no output price' => [['output_per_mtok' => null], 'output_per_mtok'];
        yield 'negative input' => [['input_per_mtok' => '-1'], 'input_per_mtok'];
        yield 'no source' => [['source' => ''], 'source'];
        yield 'no date' => [['effective_from' => null], 'effective_from'];
        yield 'bad provider' => [['provider' => 'x'], 'provider'];
    }

    #[DataProvider('invalidPrices')]
    public function test_add_price_rejects_invalid_input(array $override, string $field): void
    {
        $before = AiModelPrice::query()->count();

        $this->page()->callAction('add_price', $this->price($override))->assertHasActionErrors([$field]);

        $this->assertSame($before, AiModelPrice::query()->count());
    }

    public function test_price_for_an_existing_provider_model_date_is_a_validation_error_not_an_overwrite(): void
    {
        $page = $this->page();
        $page->callAction('add_price', $this->price());

        $page->callAction('add_price', $this->price(['input_per_mtok' => '99']))->assertHasActionErrors(['effective_from']);

        $this->assertSame('3.000000', AiModelPrice::query()->where('model', 'new-model-x')->sole()->input_per_mtok);
    }

    public function test_prices_and_rates_cannot_be_deleted_but_topups_and_budgets_can(): void
    {
        $page = $this->page();

        $page->assertActionExists('deleteTopup')->assertActionExists('deleteBudget')
            ->assertActionDoesNotExist('delete_price')->assertActionDoesNotExist('delete_rate');
    }

    // --- forged calls ---------------------------------------------------------------------

    /** Every row of every table the actions touch, so "nothing changed" compares values, not counts. */
    private function snapshot(): array
    {
        return [
            'topups' => AiCreditTopup::query()->orderBy('id')->get()->toArray(),
            'budgets' => AiProviderBudget::query()->orderBy('id')->get()->toArray(),
            'rates' => AiExchangeRate::query()->orderBy('id')->get()->toArray(),
            'prices' => AiModelPrice::query()->orderBy('id')->get()->toArray(),
            'events' => AiUsageEvent::query()->orderBy('id')->get()->toArray(),
        ];
    }

    private function seedExisting(): void
    {
        AiCreditTopup::query()->create($this->topup());
        AiProviderBudget::query()->create($this->budget(['monthly_amount' => '100.00']));
        $this->usage('openai', null, model: 'm')->forceFill(['input_tokens' => 1_000_000, 'output_tokens' => 0])->save();
    }

    /** @return iterable<string, array{string, array<string, mixed>}> VALID payloads: a denial is never a validation failure */
    public static function writingActions(): iterable
    {
        yield 'add_topup' => ['add_topup', ['provider' => 'anthropic', 'amount' => '50.00', 'currency' => 'USD', 'purchased_at' => '2026-11-20', 'expires_at' => null, 'note' => 'x']];
        yield 'set_budget overwrite' => ['set_budget', ['provider' => 'gemini', 'monthly_amount' => '10', 'currency' => 'EUR', 'effective_from' => '2026-11-01']];
        yield 'add_rate' => ['add_rate', ['rate' => '1.1', 'effective_from' => '2026-11-27', 'source' => 'x']];
        yield 'add_price' => ['add_price', ['provider' => 'openai', 'model' => 'm', 'input_per_mtok' => '1', 'output_per_mtok' => '1', 'effective_from' => '2026-11-27', 'source' => 'x', 'reprice' => true]];
    }

    #[DataProvider('writingActions')]
    public function test_the_valid_payload_is_accepted_for_super_admin(string $action, array $data): void
    {
        $this->seedExisting();
        $before = $this->snapshot();

        $this->page()->callAction($action, $data)->assertHasNoActionErrors();

        $this->assertNotSame($before, $this->snapshot()); // proves the payload is valid, so the next test is meaningful
    }

    #[DataProvider('writingActions')]
    public function test_forged_call_after_the_user_loses_super_admin_changes_nothing(string $action, array $data): void
    {
        $this->seedExisting();
        $page = $this->page();
        $page->mountAction($action)->setActionData($data);
        $before = $this->snapshot();

        $this->actingAs($this->account('admin')); // same Livewire component, another user

        $page->callMountedAction()->assertForbidden();

        $this->assertSame($before, $this->snapshot());
    }

    /** @return iterable<string, array{string}> */
    public static function deleteActions(): iterable
    {
        yield 'deleteTopup' => ['deleteTopup'];
        yield 'deleteBudget' => ['deleteBudget'];
    }

    #[DataProvider('deleteActions')]
    public function test_forged_delete_after_the_user_loses_super_admin_deletes_nothing(string $action): void
    {
        $this->seedExisting();
        $id = $action === 'deleteTopup' ? AiCreditTopup::query()->value('id') : AiProviderBudget::query()->value('id');
        $page = $this->page();
        $page->mountAction($action, ['id' => $id]);
        $before = $this->snapshot();

        $this->actingAs($this->account('admin'));

        $page->callMountedAction()->assertForbidden();

        $this->assertSame($before, $this->snapshot());
    }

    public function test_a_duplicate_rate_inserted_concurrently_becomes_a_validation_error(): void
    {
        AiExchangeRate::creating(function (): void {
            DB::table('ai_exchange_rates')->insert(['base' => 'EUR', 'quote' => 'USD', 'rate' => '9.000000', 'effective_from' => '2026-11-27', 'source' => 'racer', 'created_at' => now(), 'updated_at' => now()]);
        });

        $this->page()
            ->callAction('add_rate', ['rate' => '1.1', 'effective_from' => '2026-11-27', 'source' => 'mine'])
            ->assertHasActionErrors(['effective_from']);

        $this->assertSame(['racer'], AiExchangeRate::query()->whereDate('effective_from', '2026-11-27')->pluck('source')->all());
    }

    public function test_a_duplicate_price_inserted_concurrently_becomes_a_validation_error(): void
    {
        AiModelPrice::creating(function (): void {
            DB::table('ai_model_prices')->insert(['provider' => 'anthropic', 'model' => 'new-model-x', 'input_per_mtok' => '9', 'output_per_mtok' => '9', 'currency' => 'USD', 'effective_from' => '2026-01-01', 'source' => 'racer', 'created_at' => now(), 'updated_at' => now()]);
        });

        $this->page()->callAction('add_price', $this->price())->assertHasActionErrors(['effective_from']);

        $this->assertSame(['racer'], AiModelPrice::query()->where('model', 'new-model-x')->pluck('source')->all());
    }

    public function test_an_admin_cannot_mount_the_page_to_reach_any_action(): void
    {
        $this->actAs('admin');

        Livewire::test(AiUsageCostsPage::class)->assertForbidden();

        $this->assertSame(['topups' => 0, 'budgets' => 0, 'rates' => 1, 'prices' => AiModelPrice::query()->count(), 'events' => 0], $this->counts());
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        return [
            'topups' => AiCreditTopup::query()->count(),
            'budgets' => AiProviderBudget::query()->count(),
            'rates' => AiExchangeRate::query()->count(),
            'prices' => AiModelPrice::query()->count(),
            'events' => AiUsageEvent::query()->count(),
        ];
    }

    public function test_lists_show_current_topups_budgets_rates_and_prices(): void
    {
        AiCreditTopup::query()->create($this->topup(['note' => 'Invoice 42']));
        AiProviderBudget::query()->create($this->budget(['monthly_amount' => '123.45']));
        AiExchangeRate::query()->create(['base' => 'EUR', 'quote' => 'USD', 'rate' => '1.234500', 'effective_from' => '2026-06-01', 'source' => 'ECB list test']);
        AiModelPrice::query()->create([
            'provider' => 'openai', 'model' => 'listed-model', 'input_per_mtok' => '1.5', 'output_per_mtok' => '2.5',
            'currency' => 'USD', 'effective_from' => '2026-02-02', 'source' => 'price list test',
        ]);

        $this->page()
            ->assertSee('Invoice 42')->assertSee('123.45')
            ->assertSee('1.2345')->assertSee('ECB list test')
            ->assertSee('listed-model')->assertSee('price list test');
    }

    public function test_notifications_are_translated(): void
    {
        app()->setLocale('nl');

        $this->page()
            ->callAction('add_topup', $this->topup())
            ->assertNotified(__('intelligence::ai_usage.notifications.topup_saved'));

        $this->assertSame('Tegoed toegevoegd', __('intelligence::ai_usage.notifications.topup_saved'));
    }
}
