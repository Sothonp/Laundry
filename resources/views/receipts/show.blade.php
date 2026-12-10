<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Receipt {{ $transaction->code }}</title>
    <style>
        @include('receipts._styles')
        body { background: #f1f5f9; }
        .sheet { width: 80mm; max-width: 100%; margin: 16px auto; background: #fff; padding: 6mm 5mm; box-shadow: 0 1px 4px rgba(0,0,0,.15); }
        .actions { width: 80mm; max-width: 100%; margin: 16px auto 0; display: flex; gap: 8px; font-family: 'Segoe UI', Arial, sans-serif; }
        .actions a, .actions button { flex: 1; text-align: center; padding: 9px 10px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; font-size: 13px; font-weight: 600; text-decoration: none; cursor: pointer; }
        .actions .primary { background: #0d9488; border-color: #0d9488; color: #fff; }
        @page { size: 80mm auto; margin: 0; }
        @media print {
            body { background: #fff; }
            .actions { display: none; }
            .sheet { box-shadow: none; margin: 0; width: 100%; padding: 4mm; }
        }
    </style>
</head>
<body>
    <div class="actions">
        <button type="button" class="primary" onclick="window.print()">Print</button>
        <a href="{{ route('receipts.pdf', $transaction->code) }}">Download PDF</a>
        <a href="{{ route('transactions.show', $transaction->code) }}">Back</a>
    </div>
    <div class="sheet">
        @include('receipts.document')
    </div>
</body>
</html>
