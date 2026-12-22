<?php

namespace Modules\Magazijn\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Magazijn\Services\StockExport;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportController extends Controller
{
    public function __invoke(Request $request, StockExport $export): BinaryFileResponse
    {
        $data = $request->validate(['scope' => ['nullable', 'in:all,counted']]);
        $path = tempnam(sys_get_temp_dir(), 'stock');
        $export->write($path, ($data['scope'] ?? 'counted') === 'counted');

        return response()
            ->download($path, 'bertels-voorraad-'.now()->format('Y-m-d-Hi').'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend();
    }
}
