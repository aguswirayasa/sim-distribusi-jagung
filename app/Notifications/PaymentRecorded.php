<?php

namespace App\Notifications;

use App\Models\Payment;
use App\Services\PaymentService;

/** To the buyer: the admin recorded their transfer (B-07, B-08). */
class PaymentRecorded extends OrderNotification
{
    private readonly string $balance;

    public function __construct(public readonly Payment $payment)
    {
        parent::__construct($payment->order);
        $this->balance = app(PaymentService::class)->balance($this->order);
    }

    protected function title(): string
    {
        return "Pembayaran {$this->order->code} dicatat";
    }

    protected function body(): string
    {
        $rest = bccomp($this->balance, '0', 2) > 0
            ? 'Sisa tagihan '.rupiah($this->balance).'.'
            : 'Pesanan sudah lunas. Terima kasih.';

        return sprintf('%s diterima tanggal %s. %s', rupiah($this->payment->amount), tanggal($this->payment->paid_at), $rest);
    }

    protected function icon(): string
    {
        return 'wallet';
    }
}
