<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Receipt {{ $transaction->code }}</title>
    <style>
        @include('receipts._styles')
        @page { margin: 12px 10px; }
    </style>
</head>
<body>
    @include('receipts.document')
</body>
</html>
