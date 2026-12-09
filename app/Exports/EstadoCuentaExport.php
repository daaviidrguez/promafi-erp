<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class EstadoCuentaExport implements FromArray, WithHeadings
{
    /**
     * @param  array<int, array{fecha: string, tipo: string, referencia: string, descripcion: string, cargo: float, abono: float, saldo: float}>  $lineas
     */
    public function __construct(
        protected array $lineas,
        protected float $totalCargos,
        protected float $totalAbonos,
        protected float $saldoFinal,
        protected string $clienteNombre,
        protected bool $esReporteCobranza = false,
    ) {}

    public function headings(): array
    {
        return [
            'Fecha',
            'Tipo',
            'Referencia',
            'Descripción',
            'Cargo',
            'Abono',
            'Saldo',
        ];
    }

    public function array(): array
    {
        $rows = collect($this->lineas)->map(fn (array $l) => [
            $l['fecha'],
            $l['tipo'],
            $l['referencia'],
            $l['descripcion'],
            round($l['cargo'], 2),
            round($l['abono'], 2),
            round($l['saldo'], 2),
        ])->all();

        $rows[] = ['', '', '', '', '', '', ''];
        $rows[] = [
            '',
            '',
            '',
            'Total cargos',
            round($this->totalCargos, 2),
            '',
            '',
        ];
        $rows[] = [
            '',
            '',
            '',
            'Total abonos',
            '',
            round($this->totalAbonos, 2),
            '',
        ];
        $rows[] = [
            '',
            '',
            '',
            'Saldo final',
            '',
            '',
            round($this->saldoFinal, 2),
        ];
        $rows[] = ['', '', '', ($this->esReporteCobranza ? 'Reporte de Cobranza' : 'Estado de Cuenta').': '.$this->clienteNombre, '', '', ''];

        return $rows;
    }
}
