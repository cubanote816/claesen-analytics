<?php

namespace Modules\Intelligence\Tests\Feature;

use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Intelligence\Filament\Pages\ProjectIntelligenceDetail;
use Modules\Intelligence\Models\BillingAlert;
use Modules\Performance\Models\Mirror\MirrorCost;
use Modules\Performance\Models\Mirror\MirrorInvoice;
use Modules\Performance\Models\Mirror\MirrorProject;
use Modules\Performance\Models\Mirror\MirrorRelation;
use Modules\Performance\Models\ProjectInsight;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-722 (step 1) — the Project Intelligence Detail page takes every visible
 * string from `intelligence::project_detail.*` translation keys. en and nl
 * readers see the text the page showed before, except the deliberate fix:
 * "Totaal" (invoice and cost footers) and the "Ernst" column used to be shown
 * in Dutch to English readers. fr and de readers used to get English.
 */
class ProjectDetailTranslationsTest extends TestCase
{
    use RefreshDatabase;

    private const LOCALES = ['en', 'nl', 'fr', 'de'];

    private const LANG_DIR = __DIR__.'/../../lang';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 7, 4, 12, 0, 0, 'Europe/Brussels'));
        Filament::setCurrentPanel('admin');

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);

        MirrorRelation::create(['id' => 100, 'name' => 'TC Tenkie']);
        MirrorProject::create([
            'id' => 'P20260050', 'name' => 'TC Tenkie', 'descr' => 'Veldverlichting',
            'relation_id' => 100, 'contract_price' => 50000, 'fl_active' => true, 'state' => 1, 'type' => 1,
        ]);
        MirrorInvoice::create([
            'id' => 'F1', 'project_id' => 'P20260050', 'relation_id' => 100, 'total_price_vat_excl' => 1000,
            'total_price' => 1210, 'total_paid' => 0, 'date' => '2026-05-01', 'date_expiration' => '2026-06-01', 'fl_paid' => false,
        ]);
        MirrorInvoice::create([
            'id' => 'F2', 'project_id' => 'P20260050', 'relation_id' => 100, 'total_price_vat_excl' => 500,
            'total_price' => 605, 'total_paid' => 605, 'date' => '2026-05-02', 'date_expiration' => '2026-06-02', 'fl_paid' => true,
        ]);
        MirrorInvoice::create([
            'id' => 'F3', 'project_id' => 'P20260050', 'relation_id' => 100, 'total_price_vat_excl' => 100,
            'total_price' => 121, 'total_paid' => 0, 'date' => '2026-07-01', 'date_expiration' => '2026-08-01', 'fl_paid' => false,
        ]);
        MirrorInvoice::create([
            'id' => 'CN1', 'project_id' => 'P20260050', 'relation_id' => 100, 'total_price_vat_excl' => 50,
            'total_price' => 60, 'total_paid' => 0, 'date' => '2026-06-10', 'date_expiration' => '2026-07-10', 'fl_paid' => false,
        ]);
        MirrorCost::create(['id' => 'C1', 'project_id' => 'P20260050', 'type' => 1, 'cost_price' => 10, 'quantity' => 2, 'date' => '2026-06-15', 'invoiced' => false]);
        BillingAlert::create([
            'dedup_key' => BillingAlert::buildDedupKey(2026, 6, 'partial_payment', 'P20260050'),
            'period_year' => 2026, 'period_month' => 6, 'alert_type' => 'partial_payment', 'severity' => 'high',
            'status' => 'in_review', 'project_id' => 'P20260050', 'amount_open' => 10, 'evidence_json' => [], 'recommendation' => 'Check.',
        ]);
        ProjectInsight::create([
            'project_id' => 'P20260050', 'insight_type' => 'audit_budget', 'efficiency_score' => 20.0,
            'critical_leak' => 'x', 'last_data_hash' => md5('x'), 'last_audited_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public static function pageStrings(): array
    {
        return [
            'en' => ['en', [
                'Back', 'Active', 'Contract price', 'Type', 'Status',
                'Invoiced', 'Received', 'Open balance', 'overdue', 'Total costs', 'Unbilled cost',
                'Invoices', 'Date', 'Amount excl. VAT', 'Due date', 'Credit note', 'Paid', 'Overdue',
                'Total', 'paid', 'Cost overview', '1 lines', 'Lines', 'Unbilled',
                'Guardian alerts', 'Period', 'Severity', 'Amount', 'Note', 'Partial payment', 'In review',
                'Project insights available', 'An AI analysis is available for this project (Gemini).', 'View insights',
            ], ['Totaal', 'Ernst', 'Terug', 'Actief']],
            'nl' => ['nl', [
                'Terug', 'Actief', 'Contractprijs', 'Type', 'Status',
                'Gefactureerd', 'Ontvangen', 'Open saldo', 'vervallen', 'Totale kosten', 'Niet-gefact. kost',
                'Facturen', 'Datum', 'Bedrag excl. btw', 'Vervaldatum', 'Creditnota', 'Betaald', 'Vervallen',
                'Totaal', 'betaald', 'Kosten overzicht', '1 regels', 'Regels', 'Totaalbedrag', 'Niet-gefact.',
                'Guardian alarmen', 'Periode', 'Ernst', 'Bedrag', 'Opmerking', 'Gedeeltelijke betaling', 'In beoordeling',
                'Projectinzichten beschikbaar', 'Er is een AI-analyse beschikbaar voor dit project (Gemini).', 'Bekijk inzichten',
            ], ['Severity', 'Total<', 'Back']],
            'fr' => ['fr', [
                'Retour', 'Actif', 'Prix du contrat', 'Statut',
                'Facturé', 'Encaissé', 'Solde ouvert', 'échues', 'Coûts totaux', 'Coût non fact.',
                'Factures', 'Montant HT', "Date d'échéance", 'Note de crédit', 'Payée', 'Échue',
                'Total', 'payé', 'Aperçu des coûts', '1 lignes', 'Lignes', 'Montant total', 'Non facturé',
                'Alertes Guardian', 'Période', 'Gravité', 'Montant', 'Remarque', 'Paiement partiel', 'En révision',
                'Analyses du projet disponibles', 'Voir les analyses',
            ], ['Back', 'Invoiced', 'Severity', 'Totaal', 'Ernst', 'Invoices', 'Guardian alerts', 'View insights']],
            'de' => ['de', [
                'Zurück', 'Aktiv', 'Vertragspreis', 'Typ',
                'Fakturiert', 'Eingegangen', 'Offener Saldo', 'überfällig', 'Gesamtkosten', 'Nicht fakt. Kosten',
                'Rechnungen', 'Betrag exkl. MwSt.', 'Fälligkeitsdatum', 'Gutschrift', 'Bezahlt', 'Überfällig',
                'Gesamt', 'bezahlt', 'Kostenübersicht', '1 Zeilen', 'Zeilen', 'Gesamtbetrag', 'Nicht fakturiert',
                'Guardian-Warnungen', 'Zeitraum', 'Schweregrad', 'Betrag', 'Anmerkung', 'Teilzahlung', 'In Prüfung',
                'Projekteinblicke verfügbar', 'Einblicke ansehen',
            ], ['Back', 'Invoiced', 'Severity', 'Totaal', 'Ernst', 'Invoices', 'Guardian alerts', 'View insights']],
        ];
    }

    /** @param list<string> $see @param list<string> $dontSee */
    #[DataProvider('pageStrings')]
    public function test_project_detail_text_per_locale(string $locale, array $see, array $dontSee): void
    {
        app()->setLocale($locale);
        $component = Livewire::test(ProjectIntelligenceDetail::class, ['projectId' => 'P20260050']);

        foreach ($see as $string) {
            $component->assertSee($string);
        }
        foreach ($dontSee as $string) {
            $component->assertDontSee($string, escape: false);
        }
    }

    public function test_english_readers_no_longer_see_dutch_totaal_and_ernst(): void
    {
        app()->setLocale('en');
        $component = Livewire::test(ProjectIntelligenceDetail::class, ['projectId' => 'P20260050']);

        $component->assertSee('>Total<', escape: false)
            ->assertSee('Severity')
            ->assertDontSee('Totaal')
            ->assertDontSee('Ernst');
    }

    public function test_dutch_readers_keep_totaal_and_ernst(): void
    {
        app()->setLocale('nl');
        $component = Livewire::test(ProjectIntelligenceDetail::class, ['projectId' => 'P20260050']);

        $component->assertSee('Totaal')->assertSee('Ernst');
    }

    /** @return list<string> */
    private static function dotKeys(string $locale): array
    {
        $keys = [];
        $walk = function (array $items, string $prefix) use (&$walk, &$keys): void {
            foreach ($items as $key => $value) {
                is_array($value) ? $walk($value, $prefix.$key.'.') : $keys[] = $prefix.$key;
            }
        };
        $walk(require self::LANG_DIR."/{$locale}/project_detail.php", '');
        sort($keys);

        return $keys;
    }

    public function test_project_detail_lang_files_have_identical_key_sets_in_all_locales(): void
    {
        $en = self::dotKeys('en');
        $this->assertContains('alerts.columns.severity', $en);
        foreach (['nl', 'fr', 'de'] as $locale) {
            $this->assertSame($en, self::dotKeys($locale), "project_detail.php keys differ in {$locale}");
        }
    }

    public function test_project_detail_translations_are_non_empty(): void
    {
        foreach (self::LOCALES as $locale) {
            app()->setLocale($locale);
            foreach (self::dotKeys($locale) as $key) {
                $this->assertNotSame('', trim((string) trans("intelligence::project_detail.{$key}")), "{$locale} {$key} is empty");
            }
        }
    }
}
