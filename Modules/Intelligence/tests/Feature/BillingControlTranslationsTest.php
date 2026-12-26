<?php

namespace Modules\Intelligence\Tests\Feature;

use Carbon\Carbon;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Models\User;
use Modules\Intelligence\Database\Seeders\BiConfigSeeder;
use Modules\Intelligence\Filament\Pages\MonthlyBillingControlPage;
use Modules\Intelligence\Models\BillingAlert;
use Modules\Performance\Models\Mirror\MirrorInvoice;
use Modules\Performance\Models\Mirror\MirrorProject;
use Modules\Performance\Models\Mirror\MirrorRelation;
use Modules\Performance\Models\ProjectInsight;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * CLA-722 (step 1) — the Billing Control page takes every visible string from
 * `intelligence::billing.*` translation keys. en and nl readers must see exactly
 * the text the page showed before (it used to be hard-coded `$isNl ? … : …`);
 * fr and de readers used to get English and now get their own language.
 *
 * `{p}` in an expected string stands for the localized period label.
 */
class BillingControlTranslationsTest extends TestCase
{
    use RefreshDatabase;

    private const LOCALES = ['en', 'nl', 'fr', 'de'];

    private const LANG_DIR = __DIR__.'/../../lang';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 7, 4, 12, 0, 0, 'Europe/Brussels'));
        $this->seed(BiConfigSeeder::class);
        Filament::setCurrentPanel('admin');

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('super_admin');
        $this->actingAs($user);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // -------------------------------------------------------------------------
    // Fixtures
    // -------------------------------------------------------------------------

    private function alert(string $type, string $severity, string $status, string $project, array $extra = []): BillingAlert
    {
        return BillingAlert::create(array_merge([
            'dedup_key' => BillingAlert::buildDedupKey(2026, 6, $type, $project),
            'period_year' => 2026,
            'period_month' => 6,
            'alert_type' => $type,
            'severity' => $severity,
            'status' => $status,
            'project_id' => $project,
            'relation_id' => 100,
            'recommendation' => 'Short recommendation.',
            'evidence_json' => [],
        ], $extra));
    }

    /** @return array<string, BillingAlert> */
    private function populate(): array
    {
        MirrorRelation::create(['id' => 100, 'name' => 'TC Tenkie']);
        foreach (['P20260050', 'P20260051', 'P20260052'] as $id) {
            MirrorProject::create([
                'id' => $id, 'name' => 'TC Tenkie', 'descr' => "Project {$id}",
                'relation_id' => 100, 'fl_active' => true, 'state' => 1,
            ]);
        }
        ProjectInsight::create([
            'project_id' => 'P20260050', 'insight_type' => 'audit_budget', 'efficiency_score' => 20.0,
            'critical_leak' => 'x', 'last_data_hash' => md5('x'), 'last_audited_at' => now(),
        ]);
        MirrorInvoice::create([
            'id' => 'F2026001', 'project_id' => 'P20260052', 'relation_id' => 100,
            'total_price_vat_excl' => 1000, 'total_price' => 1210, 'total_paid' => 200,
            'date' => '2026-05-01', 'date_expiration' => '2026-06-01', 'fl_paid' => false,
        ]);

        $a = $this->alert('missing_customer_invoice', 'high', 'open', 'P20260050', [
            'amount_activity_cost' => 1000, 'amount_estimated' => 5000,
            'recommendation' => 'Project P20260050 has costs in the period but no invoice yet; create the invoice in CAFCA and verify the amounts afterwards.',
            'evidence_json' => [
                'project_name' => 'X', 'client_name' => 'Y', 'costs_in_month' => 1000.0, 'hours_in_month' => 12.5,
                'workdocs_in_month' => 3, 'last_invoice_date' => '2026-01-01', 'days_since_last_invoice' => 30,
                'count_items' => 2, 'total_amount' => 500, 'cost_types' => ['M', 'A'],
            ],
        ]);
        $this->alert('unbilled_followup_cost', 'medium', 'in_review', 'P20260051', ['amount_activity_cost' => 10]);
        $this->alert('project_billing_gap', 'low', 'dismissed', 'P20260052', ['amount_activity_cost' => 10]);
        for ($i = 1; $i <= 11; $i++) {
            $this->alert('overdue_receivable', 'critical', 'open', 'PO'.$i, [
                'amount_open' => 100, 'evidence_json' => ['days_overdue' => 5 + $i],
            ]);
        }
        $this->alert('closed_with_balance', 'medium', 'open', 'PC1', ['amount_open' => 50]);
        $this->alert('credit_note', 'low', 'open', 'PN1', ['amount_open' => 50]);

        $e = $this->alert('overdue_receivable', 'high', 'resolved', 'P20260052', [
            'invoice_id' => 'F2026001', 'amount_open' => 1010,
            'reviewed_at' => '2026-06-20 10:00:00', 'resolved_at' => '2026-06-21 10:00:00',
            'resolution_notes' => 'Paid by wire.',
        ]);

        return ['a' => $a, 'e' => $e];
    }

    private function page(string $locale, string $period = '2026-06')
    {
        app()->setLocale($locale);

        return Livewire::test(MonthlyBillingControlPage::class)->call('setPeriod', $period);
    }

    /** @param list<string> $strings */
    private function assertSeeAll($component, array $strings, string $period): void
    {
        foreach ($strings as $string) {
            $component->assertSee(str_replace('{p}', $period, $string));
        }
    }

    private function periodLabel(string $locale, int $month = 6): string
    {
        app()->setLocale($locale);

        return Carbon::create(2026, $month, 1)->translatedFormat('F Y');
    }

    // -------------------------------------------------------------------------
    // Empty page: month status, counters, nav, section titles + empty states
    // -------------------------------------------------------------------------

    public static function emptyPageStrings(): array
    {
        return [
            'en' => ['en', [
                'Period:', 'Month {p} can be closed.', 'All critical and high alerts have been handled.',
                'Critical open', 'High open', 'Confirmed (action)', 'Resolved',
                'To invoice', 'Overdue', 'Closed', 'Credit notes',
                'Still to invoice for {p}', 'Projects with activity in the period where no invoice has been created yet.',
                'No outstanding billing alerts for {p}.', 'Overdue invoices',
                'Outstanding overdue amounts — not limited to the selected period.', 'No overdue receivables.',
                'Closed projects with open balance', 'Projects closed in CAFCA that still carry an open balance.',
                'No closed projects with open balance.', 'Credit notes in {p}',
                'Credit notes created in the selected period. Informational.', 'No credit notes in {p}.',
            ], ['Periode:', 'Maand', 'Kritiek open']],
            'nl' => ['nl', [
                'Periode:', 'De maand {p} kan worden afgesloten.', 'Alle kritieke en hoge meldingen zijn afgehandeld.',
                'Kritiek open', 'Hoog open', 'Bevestigd (actie)', 'Opgelost',
                'Te factureren', 'Vervallen', 'Afgesloten', "Creditnota's",
                'Nog te factureren voor {p}', 'Projecten met beweging in de periode waarvoor nog geen factuur is aangemaakt.',
                'Geen openstaande facturatiemeldingen voor {p}.', 'Vervallen facturen',
                'Openstaande vervallen bedragen — niet beperkt tot de geselecteerde periode.', 'Geen vervallen vorderingen.',
                'Afgesloten projecten met open saldo', 'Projecten gesloten in CAFCA maar met een openstaand saldo.',
                'Geen afgesloten projecten met open saldo.', "Creditnota's in {p}",
                "Creditnota's aangemaakt in de geselecteerde periode. Ter informatie.", "Geen creditnota's in {p}.",
            ], ['Period:', 'Critical open']],
            'fr' => ['fr', [
                'Période :', 'Le mois de {p} peut être clôturé.', 'Toutes les alertes critiques et élevées ont été traitées.',
                'Critiques ouvertes', 'Élevées ouvertes', 'Confirmées (action)', 'Résolues',
                'À facturer', 'Échues', 'Clôturés', 'Notes de crédit',
                'Reste à facturer pour {p}', 'Aucune alerte de facturation en suspens pour {p}.',
                'Factures échues', 'Aucune créance échue.', 'Projets clôturés avec solde ouvert',
                'Aucun projet clôturé avec solde ouvert.', 'Notes de crédit en {p}', 'Aucune note de crédit en {p}.',
            ], ['Period:', 'Critical open', 'Still to invoice', 'Overdue invoices', 'No credit notes', 'can be closed']],
            'de' => ['de', [
                'Zeitraum:', 'Der Monat {p} kann abgeschlossen werden.', 'Alle kritischen und hohen Warnungen wurden bearbeitet.',
                'Kritisch offen', 'Hoch offen', 'Bestätigt (Aktion)', 'Erledigt',
                'Zu fakturieren', 'Überfällig', 'Abgeschlossen', 'Gutschriften',
                'Noch zu fakturieren für {p}', 'Keine offenen Abrechnungswarnungen für {p}.',
                'Überfällige Rechnungen', 'Keine überfälligen Forderungen.', 'Abgeschlossene Projekte mit offenem Saldo',
                'Keine abgeschlossenen Projekte mit offenem Saldo.', 'Gutschriften in {p}', 'Keine Gutschriften in {p}.',
            ], ['Period:', 'Critical open', 'Still to invoice', 'Overdue invoices', 'No credit notes', 'can be closed']],
        ];
    }

    /** @param list<string> $see @param list<string> $dontSee */
    #[DataProvider('emptyPageStrings')]
    public function test_empty_page_text_per_locale(string $locale, array $see, array $dontSee): void
    {
        $p = $this->periodLabel($locale);
        $component = $this->page($locale);

        $this->assertSeeAll($component, $see, $p);
        foreach ($dontSee as $string) {
            $component->assertDontSee($string);
        }
    }

    public static function inProgressStrings(): array
    {
        return [
            'en' => ['en', ['Month {p} is still in progress.', 'Not yet assessable — wait until the month has ended.']],
            'nl' => ['nl', ['De maand {p} loopt nog.', 'Nog niet te beoordelen — wacht tot de maand is afgelopen.']],
            'fr' => ['fr', ['Le mois de {p} est encore en cours.', 'Pas encore évaluable — attendez la fin du mois.']],
            'de' => ['de', ['Der Monat {p} läuft noch.', 'Noch nicht bewertbar — warten Sie, bis der Monat beendet ist.']],
        ];
    }

    /** @param list<string> $see */
    #[DataProvider('inProgressStrings')]
    public function test_month_in_progress_text_per_locale(string $locale, array $see): void
    {
        $p = $this->periodLabel($locale, 8);
        $component = $this->page($locale, '2026-08');

        $this->assertSeeAll($component, $see, $p);
    }

    // -------------------------------------------------------------------------
    // Populated page: cannot-close status, columns, statuses, types, amounts,
    // row buttons, show-more footer, overdue stats
    // -------------------------------------------------------------------------

    public static function populatedStrings(): array
    {
        return [
            'en' => ['en', [
                'Month {p} cannot be closed yet.', 'Resolve outstanding alerts before closing the month in CAFCA.',
                'Type', 'Project', 'Severity', 'Status', 'Amount ?', 'Recommendation', 'Actions', 'View full details',
                'Amount type varies: detected cost (invoicing), open balance (receivables), credit amount.',
                'Review', 'Confirm', 'Dismiss', 'Resolve', 'Reopen', 'more', 'less', 'Insights',
                'In review', 'Dismissed', 'Not yet reviewed — click Review to start.', 'Someone is reviewing this alert.',
                'Dismissed (false positive or already handled). Use Reopen if incorrect.',
                'Detected cost', 'Unbilled cost', 'Open balance', 'Missing invoice', 'Billing gap',
                'Showing top 10 of 11 alerts', 'Show all 11 alerts', 'Show less',
                'Max. days overdue', 'Total open', '3 alert(s)', '11 alert(s)',
                'This section is not limited to the selected month. It shows all outstanding overdue amounts requiring attention today.',
            ], ['Aanbeveling', 'Toon alle', 'Bevestigen']],
            'nl' => ['nl', [
                'De maand {p} kan nog niet worden afgesloten.', 'Los de openstaande meldingen op voor u de maand afsluit in CAFCA.',
                'Type', 'Project', 'Ernst', 'Status', 'Bedrag ?', 'Aanbeveling', 'Acties', 'Volledige details bekijken',
                'Bedrag varieert per meldingstype: gedetecteerde kost (facturatie), open saldo (vorderingen), creditbedrag.',
                'Review', 'Bevestigen', 'Afwijzen', 'Oplossen', 'Heropenen', 'meer', 'minder', 'Inzichten',
                'In behandeling', 'Afgewezen', 'Nog niet bekeken — klik Review om de melding te behandelen.',
                'Iemand bekijkt deze melding.',
                'Afgewezen (vals alarm of al behandeld). Gebruik Heropenen als dit onjuist is.',
                'Gedetecteerde kost', 'Niet-gefact. kost', 'Open saldo', 'Ontbrekende factuur', 'Factuurkloof',
                'Top 10 van 11 meldingen getoond', 'Toon alle 11 meldingen', 'Minder tonen',
                'Max. achterstand (dagen)', 'Totaal open', '3 melding(en)', '11 melding(en)',
                'Deze sectie is niet beperkt tot de gekozen maand. Ze toont alle openstaande vervallen bedragen die vandaag aandacht vragen.',
            ], ['Recommendation', 'Show all', 'Confirm']],
            'fr' => ['fr', [
                'Le mois de {p} ne peut pas encore être clôturé.',
                'Résolvez les alertes en suspens avant de clôturer le mois dans CAFCA.',
                'Projet', 'Gravité', 'Statut', 'Montant ?', 'Recommandation', 'Voir tous les détails',
                'Réviser', 'Confirmer', 'Écarter', 'Résoudre', 'Rouvrir', 'Analyses',
                'En révision', 'Écartée', 'Coût détecté', 'Coût non facturé', 'Solde ouvert',
                'Facture manquante', 'Écart de facturation',
                'Les 10 premières sur 11 alertes affichées', 'Tout afficher (11 alertes)', 'Afficher moins',
                'Retard max. (jours)', 'Total ouvert', '3 alerte(s)', '11 alerte(s)',
            ], ['Severity', 'Recommendation', 'Showing top', 'Show all', '>Confirm<', '>Resolve<', '>Reopen<', 'Detected cost', 'alert(s)', 'Month ']],
            'de' => ['de', [
                'Der Monat {p} kann noch nicht abgeschlossen werden.',
                'Erledigen Sie die offenen Warnungen, bevor Sie den Monat in CAFCA abschließen.',
                'Typ', 'Projekt', 'Schweregrad', 'Status', 'Betrag ?', 'Empfehlung', 'Aktionen', 'Alle Details anzeigen',
                'Prüfen', 'Bestätigen', 'Verwerfen', 'Erledigen', 'Wieder öffnen', 'Einblicke',
                'In Prüfung', 'Verworfen', 'Erkannte Kosten', 'Nicht fakturierte Kosten', 'Offener Saldo',
                'Fehlende Rechnung', 'Abrechnungslücke',
                'Top 10 von 11 Warnungen angezeigt', 'Alle 11 Warnungen anzeigen', 'Weniger anzeigen',
                'Max. Verzug (Tage)', 'Gesamt offen', '3 Warnung(en)', '11 Warnung(en)',
            ], ['Severity', 'Recommendation', 'Showing top', 'Show all', '>Confirm<', '>Resolve<', '>Reopen<', 'Detected cost', 'alert(s)', 'Month ']],
        ];
    }

    /** @param list<string> $see @param list<string> $dontSee */
    #[DataProvider('populatedStrings')]
    public function test_populated_page_text_per_locale(string $locale, array $see, array $dontSee): void
    {
        $this->populate();
        $p = $this->periodLabel($locale);
        $component = $this->page($locale);

        $this->assertSeeAll($component, $see, $p);
        foreach ($dontSee as $string) {
            $component->assertDontSee(str_replace('{p}', $p, $string), escape: false);
        }
    }

    // -------------------------------------------------------------------------
    // Detail modal (project alert + invoice alert)
    // -------------------------------------------------------------------------

    public static function modalStrings(): array
    {
        return [
            'en' => ['en', [
                'Period:', 'Project & client', 'Reference', 'Project name', 'Client', 'Amount', 'Detected cost',
                'Contract price:', 'Recommendation', 'Evidence (from CAFCA)', 'Costs in period', 'Hours in period',
                'Work documents', 'Last invoice', 'Days without invoice', 'Cost line items', 'Total unbilled', 'Cost types',
                'Detected cost is not an automatic invoice amount. The billable amount is determined by you in CAFCA.',
                'Open project details', 'View project insights', 'Links', 'Audit', 'Created', 'Close',
            ], [
                'Invoice', 'Invoice no.', 'Total (incl. VAT)', 'Paid', 'Open balance', 'Due date', 'days overdue',
                'Payment status', 'Not paid (CAFCA)', 'Reviewed at', 'Resolved at', 'Notes',
            ]],
            'nl' => ['nl', [
                'Periode:', 'Project & klant', 'Referentie', 'Projectnaam', 'Klant', 'Bedrag', 'Gedetecteerde kost',
                'Contractprijs:', 'Aanbeveling', 'Bewijs (uit CAFCA)', 'Kosten in periode', 'Uren in periode',
                'Werkdocumenten', 'Laatste factuur', 'Dagen zonder factuur', 'Kostenlijnen', 'Totaal niet-gefact.', 'Kostentypes',
                'Gedetecteerde kost is geen automatisch factuurbedrag. Het te factureren bedrag bepaalt u zelf in CAFCA.',
                'Projectdetails openen', 'Projectinzichten bekijken', 'Links', 'Audit', 'Aangemaakt', 'Sluiten',
            ], [
                'Factuur', 'Factuurnr.', 'Totaal (incl. BTW)', 'Betaald', 'Open saldo', 'Vervaldatum', 'dagen achterstallig',
                'Betaalstatus', 'Niet betaald (CAFCA)', 'Beoordeeld op', 'Opgelost op', 'Notities',
            ]],
            'fr' => ['fr', [
                'Période :', 'Projet et client', 'Référence', 'Nom du projet', 'Client', 'Montant', 'Coût détecté',
                'Prix du contrat :', 'Recommandation', 'Éléments (issus de CAFCA)', 'Coûts sur la période',
                'Heures sur la période', 'Documents de travail', 'Dernière facture', 'Jours sans facture',
                'Lignes de coûts', 'Total non facturé', 'Types de coûts', 'Ouvrir les détails du projet',
                'Voir les analyses du projet', 'Liens', 'Audit', 'Créée le', 'Fermer',
            ], [
                'Facture', 'N° de facture', 'Total (TVA incl.)', 'Solde ouvert', 'Échéance', 'jours de retard',
                'Statut de paiement', 'Non payée (CAFCA)', 'Révisée le', 'Résolue le', 'Notes',
            ]],
            'de' => ['de', [
                'Zeitraum:', 'Projekt & Kunde', 'Referenz', 'Projektname', 'Kunde', 'Betrag', 'Erkannte Kosten',
                'Vertragspreis:', 'Empfehlung', 'Nachweis (aus CAFCA)', 'Kosten im Zeitraum', 'Stunden im Zeitraum',
                'Arbeitsdokumente', 'Letzte Rechnung', 'Tage ohne Rechnung', 'Kostenpositionen', 'Gesamt nicht fakturiert',
                'Kostenarten', 'Projektdetails öffnen', 'Projekteinblicke anzeigen', 'Links', 'Audit', 'Erstellt', 'Schließen',
            ], [
                'Rechnung', 'Rechnungsnr.', 'Gesamt (inkl. MwSt.)', 'Offener Saldo', 'Fälligkeitsdatum', 'Tage überfällig',
                'Zahlungsstatus', 'Nicht bezahlt (CAFCA)', 'Geprüft am', 'Erledigt am', 'Notizen',
            ]],
        ];
    }

    /** @param list<string> $projectModal @param list<string> $invoiceModal */
    #[DataProvider('modalStrings')]
    public function test_detail_modal_text_per_locale(string $locale, array $projectModal, array $invoiceModal): void
    {
        $alerts = $this->populate();
        $p = $this->periodLabel($locale);

        $component = $this->page($locale)->call('openModal', $alerts['a']->id);
        $this->assertSeeAll($component, $projectModal, $p);

        $component->call('openModal', $alerts['e']->id);
        $this->assertSeeAll($component, $invoiceModal, $p);
    }

    public function test_modal_in_english_and_dutch_keeps_the_project_name_and_client_labels(): void
    {
        $alerts = $this->populate();

        $this->page('nl')->call('openModal', $alerts['a']->id)->assertSeeInOrder(['Projectnaam', 'Project P20260050', 'Klant', 'TC Tenkie']);
        $this->page('en')->call('openModal', $alerts['a']->id)->assertSeeInOrder(['Project name', 'Project P20260050', 'Client', 'TC Tenkie']);
    }

    // -------------------------------------------------------------------------
    // Navigation badge + key parity
    // -------------------------------------------------------------------------

    public function test_navigation_badge_comes_from_a_key_and_stays_beta_in_every_locale(): void
    {
        foreach (self::LOCALES as $locale) {
            app()->setLocale($locale);
            $this->assertSame('BETA', trans('intelligence::billing.badge.beta'));
            $this->assertSame('BETA', MonthlyBillingControlPage::getNavigationBadge());
        }
    }

    /** @return list<string> */
    private static function dotKeys(string $file, string $locale): array
    {
        $keys = [];
        $walk = function (array $items, string $prefix) use (&$walk, &$keys): void {
            foreach ($items as $key => $value) {
                is_array($value) ? $walk($value, $prefix.$key.'.') : $keys[] = $prefix.$key;
            }
        };
        $walk(require self::LANG_DIR."/{$locale}/{$file}.php", '');
        sort($keys);

        return $keys;
    }

    public function test_billing_lang_files_have_identical_key_sets_in_all_locales(): void
    {
        $en = self::dotKeys('billing', 'en');
        $this->assertContains('statuses.in_review', $en);
        foreach (['nl', 'fr', 'de'] as $locale) {
            $this->assertSame($en, self::dotKeys('billing', $locale), "billing.php keys differ in {$locale}");
        }
    }

    public function test_billing_translations_are_non_empty_and_keep_placeholders(): void
    {
        foreach (self::LOCALES as $locale) {
            app()->setLocale($locale);
            foreach (self::dotKeys('billing', $locale) as $key) {
                $this->assertNotSame('', trim((string) trans("intelligence::billing.{$key}")), "{$locale} {$key} is empty");
            }
            foreach (['month_status.can_close_title', 'sections.billing.title', 'sections.credit.empty'] as $key) {
                $this->assertStringContainsString(':period', trans("intelligence::billing.{$key}", ['period' => ':period']));
            }
            $this->assertStringContainsString('3', trans('intelligence::billing.alerts_count', ['count' => 3]));
            $this->assertStringNotContainsString(':count', trans('intelligence::billing.alerts_count', ['count' => 3]));
        }
    }
}
