<!doctype html><html><head><meta charset="utf-8"><style>
@page { size: A4; margin: 58pt 55pt 62pt; }
body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; line-height: 1.6; color: #000; }
footer { position: fixed; bottom: -35pt; left: 0; right: 0; text-align: center; font-size: 8pt; line-height: 1.2; }
.page { page-break-after: auto; }
h3 { page-break-after: avoid; }
tr { page-break-inside: avoid; }
p { margin: 0 0 13pt; text-align: justify; } .center { text-align:center; }
h3 { font-size: 10pt; margin: 15pt 0 8pt; text-decoration: underline; }
ol { padding-left: 23pt; margin: 0; } li { padding-left: 2pt; margin-bottom: 2pt; text-align: justify; }
table { width:100%; border-collapse:collapse; font-size:9pt; line-height:1.6; } td { width:50%; vertical-align:top; padding:0 12pt 12pt 0; }
.disclaimer { margin-top:45pt; font-size:9pt; font-style:italic; }
@include('documents.partials.vendor-sign-style')
</style></head><body><footer>Guidelines for PM-Surya Ghar: Muft Bijli Yojana<br>Central Financial Assistance to Residential Consumers</footer>
@foreach($pages as $page)<div class="page">{!! $page !!}</div>@endforeach
</body></html>
