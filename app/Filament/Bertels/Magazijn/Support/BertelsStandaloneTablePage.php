<?php

declare(strict_types=1);

namespace App\Filament\Bertels\Magazijn\Support;

use Filament\Pages\Page;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;

/**
 * MAG-18 C: a plain page (not a resource list) that shows a Filament table. It exists so the page can use
 * {@see BertelsTablePage}, whose overrides call `parent::` the way they do on `ListRecords`.
 */
abstract class BertelsStandaloneTablePage extends Page implements HasTable
{
    use InteractsWithTable;
}
