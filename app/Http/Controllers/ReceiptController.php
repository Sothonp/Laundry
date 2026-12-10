<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Services\BusinessSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ReceiptController extends Controller
{
    public function show(Transaction $transaction, BusinessSettings $settings): View
    {
        $this->authorize('view', $transaction);

        return view('receipts.show', $this->data($transaction, $settings) + ['pdf' => false]);
    }

    public function pdf(Transaction $transaction, BusinessSettings $settings): Response
    {
        $this->authorize('view', $transaction);

        return Pdf::loadView('receipts.pdf', $this->data($transaction, $settings) + ['pdf' => true])
            ->setPaper([0, 0, 226.77, 566.93]) // 80 mm wide thermal-style slip
            ->setOption('defaultFont', 'DejaVu Sans')
            ->download('receipt-'.$transaction->code.'.pdf');
    }

    /** @return array<string, mixed> */
    private function data(Transaction $transaction, BusinessSettings $settings): array
    {
        $transaction->load(['customer', 'items', 'payments.method', 'creator']);

        return [
            'transaction' => $transaction,
            'business' => $settings->all(),
        ];
    }
}
