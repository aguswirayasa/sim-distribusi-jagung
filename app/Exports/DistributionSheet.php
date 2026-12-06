<?php

namespace App\Exports;

/** Sheet "Distribusi": kg out by departure date, its breakdowns, and delivery status counts. */
class DistributionSheet extends ReportSheet
{
    public function title(): string
    {
        return 'Distribusi';
    }

    protected function heading(): string
    {
        return 'Laporan distribusi';
    }

    protected function build(): void
    {
        $dist = $this->report['distribution'];
        $deliveries = $this->report['deliveries'];
        $totals = $dist['totals'];

        $this->line(['Jagung terkirim (kg)', [$totals['qty_kg'], self::KG]]);
        $this->line(['Pengiriman berangkat', [$totals['count'], self::COUNT]]);
        $this->line(['Nilai penjualan (Rp)', [$totals['value'], self::RUPIAH]]);
        $this->line([]);

        $this->table(
            'Status pengiriman',
            ['Status', 'Pengiriman'],
            array_map(fn (array $r) => [$r['status']->label(), [$r['count'], self::COUNT]], $deliveries['by_status']),
            ['Total', [$deliveries['totals']['count'], self::COUNT]],
        );

        $total = ['Total', [$totals['count'], self::COUNT], [$totals['qty_kg'], self::KG]];
        $breakdown = fn (array $rows) => array_map(fn (array $r) => [$r['label'], [$r['count'], self::COUNT], [$r['qty_kg'], self::KG]], $rows);

        $this->table('Per bulan', ['Bulan', 'Pengiriman', 'Jumlah (kg)'], $breakdown($dist['by_month']), $total);
        $this->table('Per kabupaten tujuan', ['Kabupaten', 'Pengiriman', 'Jumlah (kg)'], $breakdown($dist['by_regency']), $total);
        $this->table('Per pelanggan', ['Pelanggan', 'Pengiriman', 'Jumlah (kg)'], $breakdown($dist['by_customer']), $total);
        $this->table('Per kendaraan', ['Kendaraan', 'Pengiriman', 'Jumlah (kg)'], $breakdown($dist['by_vehicle']), $total);

        $this->table(
            'Rincian distribusi',
            ['Berangkat', 'Pengiriman', 'Pesanan', 'Pelanggan', 'Tujuan', 'Kendaraan', 'Pengemudi', 'Jumlah (kg)', 'Nilai (Rp)'],
            array_map(fn (array $r) => [[$r['date'], self::DATE], $r['shipment_code'], $r['order_code'], $r['customer'], $r['regency'], $r['vehicle'], $r['driver'], [$r['qty_kg'], self::KG], [$r['value'], self::RUPIAH]], $dist['rows']),
            ['Total', null, null, null, null, null, null, [$totals['qty_kg'], self::KG], [$totals['value'], self::RUPIAH]],
            'Belum ada jagung yang dikirim dalam periode ini.',
        );
    }
}
