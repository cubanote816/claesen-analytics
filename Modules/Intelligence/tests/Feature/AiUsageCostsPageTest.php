<?php

declare(strict_types=1);

namespace Modules\Intelligence\Tests\Feature;

use Livewire\Livewire;
use Modules\Core\Models\Organization;
use Modules\Intelligence\Enums\AiFeature;
use Modules\Intelligence\Filament\Pages\AiUsageCostsPage;
use Modules\Intelligence\Filament\Widgets\AiDailySpendChartWidget;
use Modules\Intelligence\Models\AiCreditTopup;
use Modules\Intelligence\Models\AiModelPrice;
use Modules\Intelligence\Models\AiProviderBudget;
use Modules\Intelligence\Models\AiUsageEvent;
use Modules\Intelligence\Services\AiUsageReportService;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * CLA-741: what the page shows. 1 EUR = 2 USD, clock fixed at 2026-11-27.
 */
final class AiUsageCostsPageTest extends AiUsageCostsTestCase
{
    private function seedScenario(): void
    {
        // Anthropic prepaid: 100 EUR, spent 10 USD = 5.00 EUR  -> 95.00 available.
        AiCreditTopup::query()->create(['provider' => 'anthropic', 'amount' => '100.00', 'currency' => 'EUR', 'purchased_at' => '2026-11-01', 'expires_at' => '2027-03-01']);
        $this->usage('anthropic', '10.000000', feature: AiFeature::LuminaireIdentification, model: 'claude-sonnet-5');

        // OpenAI prepaid: 1 EUR, spent 6 USD = 3.00 EUR -> -2.00 available (overspent).
        AiCreditTopup::query()->create(['provider' => 'openai', 'amount' => '1.00', 'currency' => 'EUR', 'purchased_at' => '2026-11-01']);
        $this->usage('openai', '6.000000', feature: AiFeature::FrameTypeNaming, model: 'gpt-5.4-nano');

        // Gemini postpaid: budget 50 USD = 25.00 EUR/month, spent 4 USD = 2.00 EUR -> 23.00, 8.0 %.
        AiProviderBudget::query()->create(['provider' => 'gemini', 'monthly_amount' => '50.00', 'currency' => 'USD', 'effective_from' => '2026-11-01']);
        $this->usage('gemini', '4.000000', feature: AiFeature::Translation, model: 'gemini-2.5-flash');
    }

    public function test_cards_show_the_exact_eur_values(): void
    {
        $this->seedScenario();
        $this->actAs('super_admin');

        Livewire::test(AiUsageCostsPage::class)
            ->assertSee('€ 95.00')   // anthropic available
            ->assertSee('€ 100.00')  // anthropic credit
            ->assertSee('€ 5.00')    // anthropic spend
            ->assertSee('€ 23.00')   // gemini available
            ->assertSee('€ 25.00')   // gemini budget
            ->assertSee('€ 2.00')    // gemini spend
            ->assertSee('8.0 %')     // gemini budget used
            ->assertSee('2027-03-01') // next expiry
            ->assertSee('claude-sonnet-5')
            ->assertSee('gemini-2.5-flash');
    }

    public function test_negative_available_is_rendered(): void
    {
        $this->seedScenario();
        $this->actAs('super_admin');

        Livewire::test(AiUsageCostsPage::class)->assertSee('-€ 2.00');
    }

    public function test_always_three_provider_cards_even_without_data(): void
    {
        $this->actAs('super_admin');

        Livewire::test(AiUsageCostsPage::class)
            ->assertSee('Gemini')->assertSee('Anthropic')->assertSee('OpenAI')
            ->assertSee(__('intelligence::ai_usage.mode.none'));
    }

    public function test_incomplete_warning_appears_only_when_unpriced_calls_exist(): void
    {
        $this->seedScenario();
        $this->actAs('super_admin');

        Livewire::test(AiUsageCostsPage::class)->assertDontSee('without a price');

        $this->usage('gemini', null);
        $this->usage('gemini', null);
        $this->usage('gemini', null, cacheHit: true); // cache hits cost nothing: not counted

        Livewire::test(AiUsageCostsPage::class)->assertSee('Incomplete: 2 calls without a price');
    }

    public function test_credentials_flag_shows_yes_or_no_and_never_a_secret(): void
    {
        config([
            'services.anthropic.key' => 'sk-ant-SECRET-MARKER-123',
            'services.openai.key' => '',
            'services.gemini.url' => 'https://example.test/v1/projects/secret-project-id/locations/eu/publishers/google/models/gemini-3-flash:generateContent',
            'services.gemini.service_account_path' => '/nonexistent/secret-path.json',
        ]);
        $this->usage('anthropic', '1.000000')->update(['error' => null]);
        $this->actAs('super_admin');

        $html = Livewire::test(AiUsageCostsPage::class)
            ->assertSee('gemini-3-flash') // model segment only
            ->html();

        $this->assertStringNotContainsString('sk-ant-SECRET-MARKER-123', $html);
        $this->assertStringNotContainsString('secret-project-id', $html);
        $this->assertStringNotContainsString('secret-path.json', $html);
        $this->assertStringNotContainsString('https://example.test', $html);

        $cards = app(AiUsageReportService::class)->providerCards();
        $this->assertTrue($cards['anthropic']['credentials_configured']);
        $this->assertFalse($cards['openai']['credentials_configured']);
        $this->assertFalse($cards['gemini']['credentials_configured']); // url set, file missing
    }

    public function test_organization_filter_changes_spend_but_not_credit(): void
    {
        $a = Organization::factory()->create(['name' => 'Alpha Org']);
        $b = Organization::factory()->create(['name' => 'Beta Org']);
        AiCreditTopup::query()->create(['provider' => 'anthropic', 'amount' => '100.00', 'currency' => 'EUR', 'purchased_at' => '2026-11-01']);
        $this->usage('anthropic', '10.000000', org: $a->id); // 5.00 EUR
        $this->usage('anthropic', '2.000000', org: $b->id);  // 1.00 EUR
        $this->actAs('super_admin');

        Livewire::test(AiUsageCostsPage::class)
            ->assertSee('Alpha Org')->assertSee('Beta Org')
            ->assertSee('€ 94.00') // 100 - 6, all companies
            ->set('organizationId', (string) $a->id)
            ->assertSee('€ 5.00')
            ->assertSee('€ 95.00')       // credit is global, only the spend is filtered
            ->assertSee('€ 100.00')
            ->assertDontSee('€ 94.00')
            ->assertSee(__('intelligence::ai_usage.filter.global_note'));
    }

    public function test_inventory_is_sorted_by_spend_with_exact_numbers(): void
    {
        $this->usage('gemini', '2.000000', feature: AiFeature::Translation);                       // 1.00 EUR
        $this->usage('gemini', '2.000000', feature: AiFeature::Translation, status: 'error');      // 1.00 EUR, 1 error
        $this->usage('gemini', '0.000000', feature: AiFeature::Translation, cacheHit: true);
        $this->usage('anthropic', '20.000000', feature: AiFeature::LuminaireIdentification);       // 10.00 EUR
        $this->usage('gemini', '2.000000', feature: AiFeature::MaterialBrain, when: '2026-09-01 10:00:00'); // outside 30 days

        $rows = collect(app(AiUsageReportService::class)->featureInventory(now()));

        $this->assertSame(
            AiFeature::LuminaireIdentification,
            $rows->first()['feature'],
        );
        $this->assertSame(AiFeature::Translation, $rows[1]['feature']);

        $translation = $rows[1];
        $this->assertSame(3, $translation['calls']);
        $this->assertSame(1, $translation['errors']);
        $this->assertSame('33.3', $translation['error_rate']);
        $this->assertSame(1, $translation['cache_hits']);
        $this->assertSame('2.00', $translation['spend_eur']);
        $this->assertSame('gemini', $translation['providers'][0]);

        $this->assertSame('10.00', $rows->first()['spend_eur']);
        $this->assertSame('fieldops', $rows->first()['module']);

        $brain = $rows->firstWhere('feature', AiFeature::MaterialBrain);
        $this->assertSame(0, $brain['calls']); // known feature with no calls in the window
        $this->assertCount(count(AiFeature::cases()) - 1, $rows); // all but unattributed (0 calls)

        $this->actAs('super_admin');

        Livewire::test(AiUsageCostsPage::class)->assertSeeInOrder([
            __('intelligence::ai_usage.features.luminaire_identification'),
            __('intelligence::ai_usage.features.translation'),
        ]);
    }

    public function test_daily_spend_is_per_provider_in_eur(): void
    {
        $this->usage('gemini', '2.000000', when: '2026-11-26 10:00:00');   // 1.00
        $this->usage('anthropic', '4.000000', when: '2026-11-26 11:00:00'); // 2.00
        $this->usage('gemini', '2.000000', when: '2026-11-27 08:00:00');   // 1.00

        $days = collect(app(AiUsageReportService::class)->dailySpend(now()));

        $this->assertCount(30, $days);
        $this->assertSame('2026-11-27', $days->first()['date']); // newest first
        $yesterday = $days->firstWhere('date', '2026-11-26');
        $this->assertSame('1.00', $yesterday['providers']['gemini']);
        $this->assertSame('2.00', $yesterday['providers']['anthropic']);
        $this->assertSame('0.00', $yesterday['providers']['openai']);
        $this->assertSame('3.00', $yesterday['total']);
    }

    public function test_latest_calls_table_shows_a_row_and_never_a_secret(): void
    {
        config(['services.anthropic.key' => 'sk-ant-SECRET-MARKER-123']);
        $user = $this->actAs('super_admin');
        $this->usage('anthropic', '10.000000', feature: AiFeature::LuminaireIdentification, model: 'claude-sonnet-5')
            ->forceFill(['user_id' => $user->id, 'input_tokens' => 1234, 'output_tokens' => 567, 'cached_input_tokens' => 89, 'latency_ms' => 4321, 'status' => 'error', 'error' => 'http_429'])->save();

        $html = Livewire::test(AiUsageCostsPage::class)
            ->assertSee('claude-sonnet-5')
            ->assertSee($user->name)
            ->assertSee('1,234')->assertSee('567')->assertSee('89')
            ->assertSee('€ 5.00')
            ->assertSee('HTTP error 429')
            ->html();

        $this->assertStringNotContainsString('sk-ant-SECRET-MARKER-123', $html);
        $this->assertSame(1, AiUsageEvent::query()->count());
    }

    public function test_latest_calls_table_paginates_by_25(): void
    {
        $events = [];
        for ($i = 0; $i < 27; $i++) {
            $events[] = $this->usage('gemini', '1.000000', model: sprintf('model-%02d', $i), when: sprintf('2026-11-27 00:%02d:00', $i));
        }
        $this->actAs('super_admin');

        Livewire::test(AiUsageCostsPage::class)
            ->assertCanSeeTableRecords(array_slice(array_reverse($events), 0, 25), inOrder: true)
            ->assertCanNotSeeTableRecords([$events[0], $events[1]]);
    }

    public function test_latest_calls_table_filters_by_provider_feature_and_status(): void
    {
        $g = $this->usage('gemini', '1.000000', feature: AiFeature::Translation);
        $a = $this->usage('anthropic', '1.000000', feature: AiFeature::LuminaireIdentification, status: 'error');
        $this->actAs('super_admin');

        Livewire::test(AiUsageCostsPage::class)
            ->filterTable('provider', 'anthropic')->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$g])
            ->removeTableFilters()
            ->filterTable('feature', 'translation')->assertCanSeeTableRecords([$g])->assertCanNotSeeTableRecords([$a])
            ->removeTableFilters()
            ->filterTable('status', 'error')->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$g]);
    }

    public function test_latest_calls_hide_legacy_error_text(): void
    {
        $this->actAs('super_admin');
        $this->usage('gemini', '1.000000', status: 'error')->forceFill(['error' => 'LEGACY_PRIVATE_CONTENT_MARKER'])->save();
        $this->usage('gemini', '1.000000', status: 'error', when: '2026-11-27 08:00:00')->forceFill(['error' => 'Customer Jane Doe: secret prompt text'])->save();

        $html = Livewire::test(AiUsageCostsPage::class)->assertSee('Error (details hidden)')->html();

        $this->assertStringNotContainsString('LEGACY_PRIVATE_CONTENT_MARKER', $html);
        $this->assertStringNotContainsString('secret prompt text', $html);
    }

    public function test_latest_calls_never_echo_a_class_shaped_prefix_from_stored_text(): void
    {
        $this->actAs('super_admin');
        $this->usage('gemini', '1.000000', status: 'error')->forceFill(['error' => 'LeakyMarkerException: LEAK-CLASS-MARKER'])->save();
        $this->usage('gemini', '1.000000', status: 'error', when: '2026-11-27 08:00:00')->forceFill(['error' => 'LeakyMarkerException: transport'])->save();
        $this->usage('gemini', '1.000000', status: 'error', when: '2026-11-27 07:00:00')->forceFill(['error' => 'LeakyMarkerException'])->save();

        $html = Livewire::test(AiUsageCostsPage::class)->assertSee('Connection failed')->assertSee('Error (details hidden)')->html();

        $this->assertStringNotContainsString('LeakyMarkerException', $html);
        $this->assertStringNotContainsString('LEAK-CLASS-MARKER', $html);
    }

    public function test_latest_calls_translate_recognized_error_codes(): void
    {
        $this->actAs('super_admin');
        foreach (['ConnectionException: transport', 'http_503', 'no_answer_text', 'no_image_data', 'missing_endpoint', 'missing_token', 'GeminiProviderException: no_answer_text', 'RequestException: http_429'] as $i => $code) {
            $this->usage('openai', '1.000000', status: 'error', when: sprintf('2026-11-27 10:%02d:00', $i))->forceFill(['error' => $code])->save();
        }

        Livewire::test(AiUsageCostsPage::class)
            ->assertSee('Connection failed')
            ->assertSee('HTTP error 503')
            ->assertSee('No answer text')
            ->assertSee('No image data')
            ->assertSee('Endpoint not configured')
            ->assertSee('Token unavailable')
            ->assertSee('HTTP error 429')
            ->assertDontSee('details hidden');
    }

    public function test_chart_data_equals_the_daily_table_and_follows_the_filter(): void
    {
        $a = Organization::factory()->create();
        $b = Organization::factory()->create();
        $this->usage('gemini', '2.000000', when: '2026-11-26 10:00:00', org: $a->id);    // 1.00
        $this->usage('anthropic', '4.000000', when: '2026-11-26 11:00:00', org: $b->id); // 2.00
        $this->usage('gemini', '6.000000', when: '2026-11-27 08:00:00', org: $a->id);    // 3.00
        $this->actAs('super_admin');

        $table = collect(app(AiUsageReportService::class)->dailySpend(now()))->reverse()->values();
        $data = Livewire::test(AiDailySpendChartWidget::class)->instance()->chartData();

        $this->assertCount(30, $data['labels']);
        $this->assertSame($table->pluck('date')->all(), $data['labels']);
        foreach ($data['datasets'] as $dataset) {
            $provider = $dataset['provider'];
            $this->assertSame($table->map(fn (array $d): float => (float) $d['providers'][$provider])->all(), $dataset['data']);
        }
        $this->assertSame(['gemini', 'anthropic', 'openai'], array_column($data['datasets'], 'provider'));
        $this->assertSame(3.0, end($data['datasets'][0]['data']));

        $filtered = Livewire::test(AiDailySpendChartWidget::class, ['organizationId' => (string) $b->id])->instance()->chartData();
        $this->assertSame(0.0, end($filtered['datasets'][0]['data']));      // gemini today belongs to org a
        $this->assertSame(2.0, $filtered['datasets'][1]['data'][28]);       // anthropic yesterday

        Livewire::test(AiUsageCostsPage::class)->assertSeeLivewire(AiDailySpendChartWidget::class);
    }

    public function test_chart_update_after_revocation_is_a_403_without_data(): void
    {
        $user = $this->actAs('super_admin');
        $widget = Livewire::test(AiDailySpendChartWidget::class);

        $user->syncRoles([]);
        $widget->call('updateChartData')->assertForbidden();

        $user = $this->actAs('super_admin');
        $widget = Livewire::test(AiDailySpendChartWidget::class);
        $user->update(['is_active' => false]);
        $widget->call('updateChartData')->assertForbidden();
    }

    public function test_chart_data_method_itself_refuses_anyone_but_super_admin(): void
    {
        $this->actAs('admin');
        $widget = new AiDailySpendChartWidget;

        try {
            $widget->chartData();
            $this->fail('chartData() returned aggregates to a non super_admin');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_chart_widget_is_never_viewable_by_others_or_on_the_dashboard(): void
    {
        $this->actAs('super_admin');
        $this->assertTrue(AiDailySpendChartWidget::canView());

        $this->actAs('admin');
        $this->assertFalse(AiDailySpendChartWidget::canView());
        Livewire::test(AiDailySpendChartWidget::class)->assertForbidden();
    }

    public function test_model_price_list_shows_only_eur_per_million_tokens(): void
    {
        AiModelPrice::query()->create([
            'provider' => 'openai', 'model' => 'eur-model', 'input_per_mtok' => '1.5', 'output_per_mtok' => '3', 'cached_input_per_mtok' => '0.15',
            'currency' => 'USD', 'effective_from' => '2026-02-02', 'source' => 's',
        ]);
        $this->actAs('super_admin');

        Livewire::test(AiUsageCostsPage::class)
            ->assertSee('eur-model')
            ->assertSee('€ 0.7500')   // 1 EUR = 2 USD
            ->assertSee('€ 1.5000')
            ->assertSee('€ 0.0750')
            ->assertDontSee('1.5 USD')->assertDontSee('3 USD')->assertDontSee('0.15 USD');
    }

    public function test_the_dashboard_never_renders_the_chart_widget(): void
    {
        foreach (['super_admin', 'admin'] as $role) {
            $this->actAs($role);

            $this->get('/')->assertOk()
                ->assertDontSee('AiDailySpendChartWidget')
                ->assertDontSee('Daily spend per provider (EUR)');
        }
    }
}
