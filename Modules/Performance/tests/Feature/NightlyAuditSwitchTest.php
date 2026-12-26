<?php

namespace Modules\Performance\Tests\Feature;

use Illuminate\Bus\Batch;
use Illuminate\Support\Env;
use Mockery;
use Modules\Cafca\Services\Cafca\EmployeeSyncService;
use Modules\Cafca\Services\Cafca\InvoiceSyncService;
use Modules\Cafca\Services\CafcaSyncService;
use Tests\TestCase;

/**
 * CLA-879: performance:sync-all queued one AI audit (AuditProjectJob) per CAFCA
 * project on the `analysis` queue every night, and no worker listens on that
 * queue: 103 076 jobs piled up in production. The nightly audit is now behind
 * performance.nightly_audit.enabled, off by default. Employee and invoice sync
 * keep running either way.
 */
class NightlyAuditSwitchTest extends TestCase
{
    private const SYNC_RESULT = ['created' => 2, 'updated' => 3];

    private function expectEmployeeAndInvoiceSync(): void
    {
        $this->mock(EmployeeSyncService::class, fn ($mock) => $mock->shouldReceive('sync')->once()->andReturn(self::SYNC_RESULT));
        $this->mock(InvoiceSyncService::class, fn ($mock) => $mock->shouldReceive('sync')->once()->andReturn(self::SYNC_RESULT));
    }

    public function test_the_nightly_audit_is_off_by_default(): void
    {
        // Read the shipped default, not a developer's local .env.
        Env::getRepository()->clear('PERFORMANCE_NIGHTLY_AUDIT_ENABLED');
        $config = require base_path('Modules/Performance/config/config.php');

        $this->assertFalse($config['nightly_audit']['enabled']);
    }

    public function test_sync_all_does_not_queue_audits_when_the_switch_is_off(): void
    {
        config(['performance.nightly_audit.enabled' => false]);
        $this->expectEmployeeAndInvoiceSync();
        $this->mock(CafcaSyncService::class, fn ($mock) => $mock->shouldNotReceive('auditProjects'));

        $this->artisan('performance:sync-all')
            ->expectsOutputToContain('Empleados: 2 creados, 3 actualizados')
            ->expectsOutputToContain('Facturas: 2 creadas, 3 actualizadas')
            ->expectsOutputToContain('Auditoría AI nocturna desactivada')
            ->doesntExpectOutputToContain('Lote de Auditoría AI despachado')
            ->assertSuccessful();
    }

    public function test_sync_all_still_queues_audits_when_the_switch_is_on(): void
    {
        config(['performance.nightly_audit.enabled' => true]);
        $this->expectEmployeeAndInvoiceSync();
        $this->mock(CafcaSyncService::class, fn ($mock) => $mock->shouldReceive('auditProjects')->once()->withNoArgs()->andReturnNull());

        $this->artisan('performance:sync-all')
            ->expectsOutputToContain('Empleados: 2 creados, 3 actualizados')
            ->expectsOutputToContain('No se encontraron proyectos para auditar')
            ->doesntExpectOutputToContain('Auditoría AI nocturna desactivada')
            ->assertSuccessful();
    }

    public function test_sync_all_reports_the_dispatched_batch_when_the_switch_is_on(): void
    {
        config(['performance.nightly_audit.enabled' => true]);
        $this->expectEmployeeAndInvoiceSync();
        $batch = Mockery::mock(Batch::class);
        $batch->id = 'batch-cla-879';
        $batch->totalJobs = 3;
        $this->mock(CafcaSyncService::class, fn ($mock) => $mock->shouldReceive('auditProjects')->once()->withNoArgs()->andReturn($batch));

        $this->artisan('performance:sync-all')
            ->expectsOutputToContain('Lote de Auditoría AI despachado (ID: batch-cla-879, Jobs: 3)')
            ->doesntExpectOutputToContain('Auditoría AI nocturna desactivada')
            ->assertSuccessful();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
