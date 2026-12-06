<?php

namespace App\Notifications;

use App\Models\Payment;
use App\Services\PaymentService;

/** To the buyer: a payment record was removed (a correction), so the balance went up. */
class PaymentDeleted extends OrderNotification
{
    private readonly string $balance;

    public function __construct(public readonly Payment $payment)
    {
        parent::__construct($payment->order);
        $this->balance = app(PaymentService::class)->balance($this->order);
    }

    protected function title(): string
    {
        return "Catatan pembayaran {$this->order->code} dikoreksi";
    }

    protected function body(): string
    {
        return sprintf(
            'Pembayaran %s tanggal %s dihapus oleh admin. Sisa tagihan sekarang %s.',
            rupiah($this->payment->amount),
            tanggal($this->payment->paid_at),
            rupiah($this->balance),
        );
    }

    protected function icon(): string
    {
        return 'wallet';
    }
}
