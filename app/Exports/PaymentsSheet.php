<?php

namespace App\Exports;

/** Sheet "Pembayaran": cash by paid date, then the receivables as of today. */
class PaymentsSheet extends ReportSheet
{
    public function title(): string
    {
        return 'Pembayaran';
    }

    protected function heading(): string
    {
        return 'Laporan pembayaran';
    }

    protected function build(): void
    {
        $pay = $this->report['payments'];
        $totals = $pay['totals'];

        $this->line(['Uang diterima (Rp)', [$totals['amount'], self::RUPIAH]]);
        $this->line(['Transaksi', [$totals['count'], self::COUNT]]);
        $this->line(['Sisa tagihan saat ini (Rp)', [$pay['outstanding'], self::RUPIAH], 'per '.tanggal($pay['as_of'])]);
        $this->line([]);

        $this->table(
            'Per pelanggan',
            ['Pelanggan', 'Transaksi', 'Diterima (Rp)'],
            array_map(fn (array $r) => [$r['label'], [$r['count'], self::COUNT], [$r['amount'], self::RUPIAH]], $pay['by_customer']),
            ['Total', [$totals['count'], self::COUNT], [$totals['amount'], self::RUPIAH]],
        );

        $this->table(
            'Rincian pembayaran',
            ['Tanggal bayar', 'Pesanan', 'Pelanggan', 'Bank', 'No. referensi', 'Jumlah (Rp)'],
            array_map(fn (array $r) => [[$r['date'], self::DATE], $r['order_code'], $r['customer'], $r['bank'], $r['reference'], [$r['amount'], self::RUPIAH]], $pay['rows']),
            ['Total', null, null, null, null, [$totals['amount'], self::RUPIAH]],
            'Tidak ada pembayaran dalam periode ini.',
        );

        $this->table(
            'Sisa tagihan per pesanan (per '.tanggal($pay['as_of']).')',
            ['Pesanan', 'Pelanggan', 'Status bayar', 'Total (Rp)', 'Dibayar (Rp)', 'Sisa (Rp)'],
            array_map(fn (array $r) => [$r['code'], $r['customer'], $r['payment_status']?->label(), [$r['total'], self::RUPIAH], [$r['paid'], self::RUPIAH], [$r['balance'], self::RUPIAH]], $pay['receivables']),
            ['Total', null, null, null, null, [$pay['outstanding'], self::RUPIAH]],
            'Tidak ada tagihan yang belum lunas.',
        );
    }
}
