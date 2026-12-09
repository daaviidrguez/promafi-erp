<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class EstadoCuentaExport implements FromArray, WithStyles, WithColumnWidths, WithTitle, WithEvents
{
    private const HEADER_FILL = '0B3C5D';

    private const COLS = 8;

    /** @var array<int, array<int, mixed>>|null */
    private ?array $rows = null;

    private int $tableHeaderRow = 0;

    private int $firstDataRow = 0;

    private int $lastDataRow = 0;

    private int $totalsRow = 0;

    /**
     * @param  array<int, array{fecha: string, tipo: string, referencia: string, descripcion: string, fecha_vencimiento: string, cargo: float|null, abono: float|null, saldo: float}>  $lineas
     * @param  array{nombre: string, rfc: string, dias_credito: int, limite_credito: float, credito_disponible: float}  $clienteMeta
     * @param  array{nombre: string, rfc: string}  $empresaMeta
     */
    public function __construct(
        protected array $lineas,
        protected float $totalCargos,
        protected float $totalAbonos,
        protected float $saldoFinal,
        protected array $clienteMeta,
        protected array $empresaMeta,
        protected bool $esReporteCobranza = false,
        protected ?string $periodoTexto = null,
        protected ?float $saldoInicial = null,
        protected string $fechaGeneracion = '',
    ) {}

    public function title(): string
    {
        return $this->esReporteCobranza ? 'Cobranza' : 'Estado de cuenta';
    }

    public function array(): array
    {
        if ($this->rows === null) {
            $this->rows = $this->buildRows();
        }

        return $this->rows;
    }

    public function columnWidths(): array
    {
        return [
            'A' => 12,
            'B' => 16,
            'C' => 18,
            'D' => 42,
            'E' => 16,
            'F' => 14,
            'G' => 14,
            'H' => 14,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $styles = [
            1 => ['font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => self::HEADER_FILL]]],
            3 => ['font' => ['bold' => true, 'size' => 12]],
        ];

        if ($this->tableHeaderRow > 0) {
            $styles[$this->tableHeaderRow] = [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => self::HEADER_FILL],
                ],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ];
        }

        if ($this->totalsRow > 0) {
            $styles[$this->totalsRow] = ['font' => ['bold' => true]];
        }

        return $styles;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                if ($this->tableHeaderRow > 0 && $this->lastDataRow >= $this->firstDataRow) {
                    $range = 'A'.$this->tableHeaderRow.':H'.$this->lastDataRow;
                    $sheet->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
                    $sheet->getStyle($range)->getBorders()->getAllBorders()->getColor()->setRGB('E5E7EB');
                }

                if ($this->firstDataRow > 0 && $this->lastDataRow >= $this->firstDataRow) {
                    $moneyRange = 'F'.$this->firstDataRow.':H'.$this->lastDataRow;
                    $sheet->getStyle($moneyRange)->getNumberFormat()->setFormatCode('"$"#,##0.00');
                    $sheet->getStyle($moneyRange)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                }

                if ($this->totalsRow > 0) {
                    $sheet->getStyle('F'.$this->totalsRow.':H'.$this->totalsRow)
                        ->getNumberFormat()
                        ->setFormatCode('"$"#,##0.00');
                    $sheet->getStyle('A'.$this->totalsRow.':H'.$this->totalsRow)
                        ->getBorders()
                        ->getTop()
                        ->setBorderStyle(Border::BORDER_MEDIUM);
                    $sheet->getStyle('A'.$this->totalsRow.':H'.$this->totalsRow)
                        ->getBorders()
                        ->getTop()
                        ->getColor()
                        ->setRGB(self::HEADER_FILL);
                }

                $sheet->freezePane('A'.($this->tableHeaderRow + 1));
            },
        ];
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function buildRows(): array
    {
        $rows = [];
        $blank = $this->blankRow();

        $empresaNombre = $this->empresaMeta['nombre'] !== '' ? $this->empresaMeta['nombre'] : 'Empresa';
        $titulo = $this->esReporteCobranza ? 'Reporte de Cobranza' : 'Estado de Cuenta';

        $rows[] = [$empresaNombre, '', '', '', '', '', '', ''];
        $rows[] = [
            $this->empresaMeta['rfc'] !== '' ? 'RFC: '.$this->empresaMeta['rfc'] : '',
            '', '', '', '', '', '', '',
        ];
        $rows[] = [$titulo, '', '', '', '', '', '', ''];
        $rows[] = [
            'Generado: '.($this->fechaGeneracion !== '' ? $this->fechaGeneracion : now()->format('d/m/Y H:i')),
            '', '', '', '', '', '', '',
        ];
        $rows[] = $blank;

        $rows[] = ['Cliente', $this->clienteMeta['nombre'], '', '', '', '', '', ''];
        $rows[] = [
            'RFC',
            $this->clienteMeta['rfc'] !== '' ? $this->clienteMeta['rfc'] : '—',
            '', '', '', '', '', '',
        ];
        $rows[] = [
            'Período',
            $this->periodoTexto !== null && $this->periodoTexto !== '' ? $this->periodoTexto : 'Todas las fechas',
            '', '', '', '', '', '',
        ];
        $rows[] = [
            'Crédito',
            sprintf(
                'Días: %d  |  Límite: $%s  |  Disponible: $%s',
                (int) $this->clienteMeta['dias_credito'],
                number_format((float) $this->clienteMeta['limite_credito'], 2, '.', ','),
                number_format((float) $this->clienteMeta['credito_disponible'], 2, '.', ',')
            ),
            '', '', '', '', '', '',
        ];
        $rows[] = $blank;

        $this->tableHeaderRow = count($rows) + 1;
        $rows[] = [
            'Fecha',
            'Tipo',
            'Referencia',
            'Descripción',
            'Fecha vencimiento',
            'Cargo',
            'Abono',
            'Saldo',
        ];

        $this->firstDataRow = count($rows) + 1;

        if ($this->saldoInicial !== null) {
            $rows[] = [
                '',
                'Saldo inicial',
                '',
                'Saldo al inicio del período',
                '',
                null,
                null,
                round($this->saldoInicial, 2),
            ];
        }

        foreach ($this->lineas as $l) {
            $cargo = $l['cargo'] ?? null;
            $abono = $l['abono'] ?? null;
            $rows[] = [
                $l['fecha'],
                $l['tipo'],
                $l['referencia'],
                $l['descripcion'],
                $l['fecha_vencimiento'] !== '' ? $l['fecha_vencimiento'] : '—',
                ($cargo !== null && (float) $cargo > 0) ? round((float) $cargo, 2) : null,
                ($abono !== null && (float) $abono > 0) ? round((float) $abono, 2) : null,
                round((float) $l['saldo'], 2),
            ];
        }

        $this->lastDataRow = count($rows);

        if ($this->lastDataRow < $this->firstDataRow) {
            $rows[] = ['', 'Sin movimientos', '', '', '', null, null, null];
            $this->lastDataRow = count($rows);
        }

        $rows[] = $blank;
        $this->totalsRow = count($rows) + 1;
        $rows[] = [
            '',
            '',
            '',
            'Totales del período',
            '',
            round($this->totalCargos, 2),
            round($this->totalAbonos, 2),
            round($this->saldoFinal, 2),
        ];

        $rows[] = $blank;
        $rows[] = [
            'Documento generado por '.$empresaNombre.'. Este reporte no sustituye la documentación fiscal oficial.',
            '', '', '', '', '', '', '',
        ];

        return $rows;
    }

    /**
     * @return array<int, string>
     */
    private function blankRow(): array
    {
        return array_fill(0, self::COLS, '');
    }
}
