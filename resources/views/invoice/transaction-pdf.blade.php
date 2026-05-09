<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8" />
    <style>
        @page {
            margin: 20mm 15mm;
        }

        body {
            font-family: sans-serif;
            font-size: 12pt;
            color: #333;
            margin: 0;
            padding: 0;
        }

        .header {
            text-align: center;
            margin-bottom: 20px;
            border-bottom: 2px solid #1e3a8a;
            padding-bottom: 12px;
        }

        .header img {
            max-height: 50px;
            margin-bottom: 8px;
        }

        .header h1 {
            font-size: 20pt;
            margin: 0 0 4px 0;
            color: #1e40af;
        }

        .header h2 {
            font-size: 13pt;
            margin: 0;
            color: #475569;
            font-weight: normal;
        }

        .info-table {
            width: 100%;
            margin-bottom: 20px;
            border-collapse: collapse;
        }

        .info-table td {
            padding: 4px 6px;
            font-size: 11pt;
            vertical-align: top;
        }

        .info-table .label {
            font-weight: bold;
            width: 38%;
            color: #334155;
        }

        .info-table .colon {
            width: 3%;
            color: #334155;
        }

        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 16px;
        }

        .items-table th {
            background: #eff6ff;
            border-bottom: 2px solid #bfdbfe;
            padding: 7px 8px;
            text-align: left;
            font-size: 11pt;
            color: #1e3a8a;
        }

        .items-table th.text-right,
        .items-table td.text-right {
            text-align: right;
        }

        .items-table td {
            border-bottom: 1px solid #e2e8f0;
            padding: 6px 8px;
            font-size: 11pt;
        }

        .total-section {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
        }

        .total-section td {
            padding: 5px 8px;
            font-size: 12pt;
        }

        .total-row td {
            font-weight: bold;
            font-size: 14pt;
            border-top: 2px solid #1e3a8a;
            color: #1e3a8a;
        }

        .total-section .text-right {
            text-align: right;
        }

        .payment-row td {
            font-size: 11pt;
            color: #475569;
        }

        .status-badge {
            display: inline-block;
            padding: 3px 12px;
            border-radius: 12px;
            background: #dcfce7;
            color: #166534;
            font-size: 10pt;
            font-weight: bold;
        }

        .footer {
            margin-top: 28px;
            text-align: center;
            border-top: 1px solid #e2e8f0;
            padding-top: 14px;
            font-size: 11pt;
            color: #64748b;
        }

        .divider {
            border: none;
            border-top: 1px solid #e2e8f0;
            margin: 16px 0;
        }
    </style>
</head>

<body>

    @php
        $displayWarungName = 'WarungLuthfan';
        $logoPath = public_path('logo-warung.png');
        $logoData = '';
        if (file_exists($logoPath)) {
            $logoType = pathinfo($logoPath, PATHINFO_EXTENSION);
            $logoContent = file_get_contents($logoPath);
            $logoData = 'data:image/' . $logoType . ';base64,' . base64_encode($logoContent);
        }
    @endphp

    <div class="header">
        @if ($logoData)
            <img src="{{ $logoData }}" alt="Logo WarungLuthfan">
        @endif
        <h1>{{ $displayWarungName }}</h1>
        <h2>Struk Transaksi Kasir</h2>
    </div>

    <table class="info-table">
        <tr>
            <td class="label">Kode Transaksi</td>
            <td class="colon">:</td>
            <td><strong>{{ $transaction->code }}</strong></td>
        </tr>
        <tr>
            <td class="label">Tanggal Transaksi</td>
            <td class="colon">:</td>
            <td>{{ \Carbon\Carbon::parse($transaction->created_at)->translatedFormat('d F Y, H:i') }} WIB</td>
        </tr>
        <tr>
            <td class="label">Metode Pembayaran</td>
            <td class="colon">:</td>
            <td>{{ strtoupper($transaction->payment_method) }}</td>
        </tr>
        <tr>
            <td class="label">Status</td>
            <td class="colon">:</td>
            <td><span class="status-badge">Selesai</span></td>
        </tr>
    </table>

    <hr class="divider">

    <table class="items-table">
        <thead>
            <tr>
                <th style="width:6%;">No</th>
                <th>Nama Barang</th>
                <th style="width:10%;" class="text-right">Qty</th>
                <th style="width:22%;" class="text-right">Harga Satuan</th>
                <th style="width:22%;" class="text-right">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($transaction->transactionItems as $index => $item)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>
                        {{ $item->item?->name ?? 'Item dihapus' }}
                        @if ($item->unit)
                            ({{ $item->unit->label }})
                        @endif
                    </td>
                    <td class="text-right">{{ $item->quantity }}</td>
                    <td class="text-right">Rp {{ number_format($item->price, 0, ',', '.') }}</td>
                    <td class="text-right">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="total-section">
        <tr class="total-row">
            <td>Total Pembayaran</td>
            <td class="text-right">Rp {{ number_format($transaction->total, 0, ',', '.') }}</td>
        </tr>
        @if ($transaction->payment_method === 'cash')
            <tr class="payment-row">
                <td>Tunai</td>
                <td class="text-right">Rp {{ number_format($transaction->cash_received ?? 0, 0, ',', '.') }}</td>
            </tr>
            <tr class="payment-row">
                <td>Kembalian</td>
                <td class="text-right">Rp {{ number_format($transaction->change ?? 0, 0, ',', '.') }}</td>
            </tr>
        @endif
    </table>

    <div class="footer">
        Terima kasih telah berbelanja di {{ $displayWarungName }}!
    </div>

</body>

</html>
