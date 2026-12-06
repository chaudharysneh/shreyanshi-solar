<div class="quotation">
    @include('documents.partials.quotation-company-header')
    <h2>CASH RECEIPT</h2>
    <table class="plain metadata">
        <tr><td>Receipt No. {{ $receiptNumber }}</td><td>Date: {{ \Carbon\Carbon::parse($receipt_date)->format('d-M-Y') }}</td></tr>
    </table>
    <table class="grid customer">
        <tr><th>Received From</th></tr>
        <tr><td><strong>{{ $consumer_name }}</strong><br>Phone: {{ $mobile_number }}
            @if (!empty($address))<br>{{ $address }}@endif
        </td></tr>
    </table>
    <table class="grid items">
        <tr><th style="width:70%">Payment Details</th><th style="width:30%">Amount (Rs.)</th></tr>
        <tr><td>Down payment towards solar installation</td><td>{{ number_format((float) $amount_received, 2) }}</td></tr>
        <tr><th>Total Cash Received</th><th>{{ number_format((float) $amount_received, 2) }}</th></tr>
    </table>
    <table class="grid closing">
        <tr>
            <td style="width:60%"><strong>Payment Mode:</strong> Cash
                @if (!empty($receipt_reference))<br><strong>Reference:</strong> {{ $receipt_reference }}@endif
            </td>
            <td style="width:40%">For, {{ $company['company_name'] ?? 'SHREYANSHI ENTERPRISES' }}<br>
                @if ($vendorImages)
                    @include('documents.partials.vendor-sign', ['images' => $vendorImages])
                    <br>
                @else
                    <br><br>
                @endif
                <strong>Authorised Signatory</strong>
            </td>
        </tr>
    </table>
</div>
