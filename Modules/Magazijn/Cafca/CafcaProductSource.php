<?php

namespace Modules\Magazijn\Cafca;

/** Lectura de productos en CAFCA. Esta interfaz no tiene métodos de escritura a propósito. */
interface CafcaProductSource
{
    /** @return iterable<CafcaProduct> */
    public function all(): iterable;

    /**
     * @param  list<string>  $barcodes
     * @return list<CafcaProduct>
     */
    public function findByBarcodes(array $barcodes): array;

    /**
     * Busca por nombre, referencia o ID. Los productos sin código de barras van primero.
     *
     * @return list<CafcaProduct>
     */
    public function search(string $term, int $limit): array;
}
