<div class="quotation bank-quotation">
    @include('documents.partials.quotation-company-header')
    <h2>{{ $quotationHeading }}</h2>
    <table class="plain metadata"><tr><td>GSTIN: {{ $company['company_tax_id'] ?? '--' }}</td><td>Date: {{ \Carbon\Carbon::parse($quotation_date)->format('d-M-Y') }}</td></tr></table>
    <table class="grid customer"><tr><th>Billing Address</th><th>Shipping Address</th></tr><tr>
        <td><strong>{{ $consumer_name }}</strong><br>Phone: {{ $mobile_number }}@if(!empty($address))<br>{{ $address }}@endif</td>
        <td><strong>{{ $consumer_name }}</strong><br>Phone: {{ $mobile_number }}@if(!empty($address))<br>{{ $address }}@endif</td>
    </tr></table>
    <table class="grid items"><tr><th style="width:70%">Description</th><th style="width:30%">Amount (Rs.)</th></tr>
        <tr><td>Total Amount</td><td>{{ number_format((float) $total_amount, 2) }}</td></tr>
        <tr><td>Amount Received</td><td>{{ number_format((float) $amount_received, 2) }}</td></tr>
        <tr><th>Amount Pending</th><th>{{ number_format((float) $amount_pending, 2) }}</th></tr>
    </table>
    <table class="grid closing"><tr><td style="width:60%"><strong>Bank Details:</strong>
        @if(!empty($company['bank_name']))<br>Bank Name: {{ $company['bank_name'] }}@endif
        @if(!empty($company['account_name']))<br>A/C Name: {{ $company['account_name'] }}@endif
        @if(!empty($company['account_number']))<br>A/C No.: {{ $company['account_number'] }}@endif
        @if(!empty($company['ifsc_code']))<br>IFSC Code: {{ $company['ifsc_code'] }}@endif
        @if(!empty($company['branch_name']))<br>Branch: {{ $company['branch_name'] }}@endif
        </td><td style="width:40%"><strong>Total Amount (Rs.): {{ number_format((float) $total_amount, 2) }}</strong><br>Amount Received (Rs.): {{ number_format((float) $amount_received, 2) }}<br><strong>Amount Pending (Rs.): {{ number_format((float) $amount_pending, 2) }}</strong></td></tr>
        <tr><td><strong>Total Payable (Rs.): {{ number_format((float) $amount_pending, 2) }}</strong><br>This is a computer-generated quotation. E. &amp; O. E.</td><td>For, {{ $company['company_name'] ?? 'SHREYANSHI ENTERPRISES' }}<br>
            @if ($vendorImages)
                @include('documents.partials.vendor-sign', ['images' => $vendorImages])
                <br>
            @else
                <br><br>
            @endif
            <strong>Authorised Signatory</strong></td></tr>
    </table>
    @if ($quotationTerms)
        <div class="quotation-terms">
            <h3>Terms &amp; Conditions</h3>
            @foreach ($quotationTerms as $term)
                <p>- {{ $term }}</p>
            @endforeach
        </div>
    @endif
</div>
