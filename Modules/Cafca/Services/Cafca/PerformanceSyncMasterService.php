<?php

namespace Modules\Cafca\Services\Cafca;

use Illuminate\Support\Facades\Log;
use Modules\Cafca\Services\CafcaSyncService;

class PerformanceSyncMasterService
{
    protected $employeeSync;

    protected $invoiceSync;

    protected $cafcaSync;

    public function __construct(
        EmployeeSyncService $employeeSync,
        InvoiceSyncService $invoiceSync,
        CafcaSyncService $cafcaSync
    ) {
        $this->employeeSync = $employeeSync;
        $this->invoiceSync = $invoiceSync;
        $this->cafcaSync = $cafcaSync;
    }

    /**
     * Run the complete synchronization pipeline.
     */
    public function runAll(): array
    {
        Log::info('Starting Performance Sync Master...');

        $results = [
            'employees' => $this->employeeSync->sync(),
            'invoices' => $this->invoiceSync->sync(),
            'audit' => null,
        ];

        // CLA-879: the nightly AI audit queues one AuditProjectJob per CAFCA
        // project (all projects, no filter) on the `analysis` queue, which no
        // worker processes. It only runs when performance.nightly_audit.enabled.
        if (! config('performance.nightly_audit.enabled')) {
            $results['audit'] = ['status' => 'disabled'];
            Log::info('Performance Sync Master: nightly AI audit disabled (performance.nightly_audit.enabled).');
            Log::info('Performance Sync Master finished.');

            return $results;
        }

        $batch = $this->cafcaSync->auditProjects();

        if ($batch) {
            $results['audit'] = [
                'batch_id' => $batch->id,
                'total_jobs' => $batch->totalJobs,
                'status' => 'dispatched',
            ];
        }

        Log::info('Performance Sync Master finished.');

        return $results;
    }
}
