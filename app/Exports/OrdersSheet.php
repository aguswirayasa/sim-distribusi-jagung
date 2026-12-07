<?php

namespace App\Exports;

/** Sheet "Pesanan": orders submitted in the period, by status, then each order. */
class OrdersSheet extends ReportSheet
{
    public function title(): string
    {
        return 'Pesanan';
    }

    protected function heading(): string
    {
        return 'Laporan pesanan';
    }

    protected function build(): void
    {
        $orders = $this->report['orders'];
        $totals = $orders['totals'];

        $this->line(['Pesanan masuk', [$totals['count'], self::COUNT]]);
        $this->line(['Jumlah dipesan (kg)', [$totals['qty_kg'], self::KG]]);
        $this->line(['Nilai kesepakatan (Rp)', [$totals['value'], self::RUPIAH]]);
        $this->line([]);

        $this->table(
            'Per status',
            ['Status', 'Pesanan', 'Jumlah (kg)', 'Nilai (Rp)'],
            array_map(fn (array $r) => [$r['status']->label(), [$r['count'], self::COUNT], [$r['qty_kg'], self::KG], [$r['value'], self::RUPIAH]], $orders['by_status']),
            ['Total', [$totals['count'], self::COUNT], [$totals['qty_kg'], self::KG], [$totals['value'], self::RUPIAH]],
        );

        $this->table(
            'Rincian pesanan',
            ['Tanggal', 'Pesanan', 'Pelanggan', 'Tujuan', 'Jumlah (kg)', 'Status', 'Nilai (Rp)'],
            array_map(fn (array $r) => [[$r['date'], self::DATE], $r['code'], $r['customer'], $r['regency'], [$r['qty_kg'], self::KG], $r['status']->label(), [$r['value'], self::RUPIAH]], $orders['rows']),
            empty: 'Tidak ada pesanan dalam periode ini.',
        );
    }
}
