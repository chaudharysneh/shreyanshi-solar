<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\InvoiceController;
use App\Models\BomProduct;
use App\Models\Invoice;
use App\Models\PdfBuilderForm;
use App\Models\User;
use App\Services\UserLogService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class InvoiceFormParityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('settings', function (Blueprint $table) {
            $table->id(); $table->string('key')->unique(); $table->text('value')->nullable(); $table->softDeletes();
        });
        foreach (['customers', 'users', 'pdf_builder_forms', 'products', 'currencies', 'technology', 'warranty', 'product'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name')->nullable();
                $table->string('title')->nullable();
                $table->json('form_data')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }
        Schema::create('taxes', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->decimal('rate');
            $table->boolean('is_active'); $table->softDeletes();
        });
        Schema::create('invoice_finance_plans', fn (Blueprint $t) => [$t->id(), $t->integer('invoice_id')]);
        Schema::create('payments', fn (Blueprint $t) => [$t->id(), $t->integer('invoice_id'), $t->timestamp('voided_at')->nullable()]);
        (require database_path('migrations/2026_04_14_134000_recreate_invoices_table.php'))->up();
        (require database_path('migrations/2026_10_30_000001_add_estimate_form_fields_to_invoices.php'))->up();
        (require database_path('migrations/2026_11_02_000001_add_table_display_to_invoices.php'))->up();
        foreach (['customers', 'users', 'pdf_builder_forms', 'currencies'] as $table) DB::table($table)->insert(['id' => 1, 'name' => 'Test']);
        DB::table('taxes')->insert(['name' => 'CGST + SGST', 'rate' => 18, 'is_active' => true]);
        $actor = new class extends User {
            public function isAdmin(): bool { return true; }
            public function checkPermissionTo($permission, $guardName = null): bool { return false; }
            public function hasMatrixPermission(string $permission): bool { return false; }
        };
        $actor->id = 1;
        $this->actingAs($actor);
        Gate::before(fn () => true);
        $this->instance(UserLogService::class, \Mockery::mock(UserLogService::class)->shouldIgnoreMissing());
    }

    private function payload(array $changes = []): array
    {
        return array_replace([
            'customer_id' => 1, 'invoice_name' => 'Test invoice', 'type' => 'residential',
            'quantity' => 3, 'price' => 0, 'price_mode' => 'bom', 'template_id' => 1,
            'currency_id' => 1, 'solar_meter_charges' => 'included', 'solar_structure_charges' => 50,
            'apply_gst' => 1, 'discount' => 10, 'subsidy_amount' => 20,
            'reference_no' => 'REF-001', 'terms_conditions' => 'Invoice-specific terms',
            'bom_specifications' => [7 => ['make' => 'Brand A', 'technical' => 'Custom specifications']],
            'products' => json_encode([['product_id' => '7', 'name' => 'Panel', 'quantity' => 2,
                'price' => 100, 'tax_rate' => 18, 'tax_label' => 'CGST + SGST', 'hsn_sac' => '008541',
                'description' => 'Custom panel description', 'technology_id' => '2', 'capacity' => '550 W']]),
        ], $changes);
    }

    private function store(array $changes = []): Invoice
    {
        $response = Invoice::withoutEvents(fn () => app(InvoiceController::class)->store(new Request($this->payload($changes))));
        $this->assertSame(201, $response->status(), $response->getContent());
        return Invoice::latest('id')->firstOrFail();
    }

    public function test_invoice_numbers_can_be_entered_and_changed_but_must_be_unique(): void
    {
        $invoice = $this->store(['invoice_no' => 'SOLAR/2026/001']);
        $this->assertSame('SOLAR/2026/001', $invoice->invoice_no);
        $other = $this->store();
        $this->assertSame('INV-00001', $other->invoice_no);

        $controller = app(InvoiceController::class);
        foreach (['SOLAR/2026/001', 'SOLAR/2026/002'] as $number) {
            $request = new Request($this->payload(['invoice_no' => $number]));
            $response = Invoice::withoutEvents(fn () => $controller->update($request, $invoice));
            $this->assertSame(200, $response->status(), $response->getContent());
            $this->assertSame($number, $invoice->fresh()->invoice_no);
        }

        $request = new Request($this->payload(['invoice_no' => $other->invoice_no]));
        foreach ([$controller->store($request), $controller->update($request, $invoice)] as $response) {
            $this->assertSame(422, $response->status());
            $this->assertArrayHasKey('invoice_no', $response->getData(true)['errors']);
        }
        $this->assertSame('SOLAR/2026/002', $invoice->fresh()->invoice_no);
    }

    public function test_invoice_can_be_saved_without_submitting_a_format(): void
    {
        $invoiceWithFormat = $this->store();
        $controller = app(InvoiceController::class);
        $payload = $this->payload();
        unset($payload['template_id']);

        $response = Invoice::withoutEvents(fn () => $controller->store(new Request($payload)));
        $this->assertSame(201, $response->status(), $response->getContent());
        $invoiceWithoutFormat = Invoice::latest('id')->firstOrFail();
        $this->assertNull($invoiceWithoutFormat->template_id);

        foreach ([$invoiceWithFormat, $invoiceWithoutFormat] as $invoice) {
            $templateId = $invoice->template_id;
            $response = Invoice::withoutEvents(fn () => $controller->update(new Request($payload), $invoice));
            $this->assertSame(200, $response->status(), $response->getContent());
            $this->assertSame($templateId, $invoice->fresh()->template_id);
        }
    }

    public function test_blank_comments_can_be_saved_to_the_template_on_create_and_update(): void
    {
        foreach ([[], ['comment' => null], ['comment' => '']] as $comment) {
            PdfBuilderForm::find(1)->update(['form_data' => [
                'estimate_comment' => ['active' => 1, 'content' => 'Previous comment'],
            ]]);
            $invoice = $this->store(array_merge(['update_template_comment' => 1], $comment));
            $this->assertSame('', $invoice->comment);
            $this->assertSame('', PdfBuilderForm::find(1)->form_data['estimate_comment']['content']);

            PdfBuilderForm::find(1)->update(['form_data' => [
                'estimate_comment' => ['active' => 1, 'content' => 'Previous comment'],
            ]]);
            $request = new Request($this->payload(array_merge(['update_template_comment' => 1], $comment)));
            $response = Invoice::withoutEvents(fn () => app(InvoiceController::class)->update($request, $invoice));
            $this->assertSame(200, $response->status(), $response->getContent());
            $this->assertSame('', $invoice->fresh()->comment);
            $this->assertSame('', PdfBuilderForm::find(1)->form_data['estimate_comment']['content']);
        }
    }

    public function test_reference_invoice_body_renders_saved_items_and_totals_as_a_pdf(): void
    {
        $invoice = $this->store();
        $invoice->customer->tax_number = '27ABCDE1234F1Z5';
        $summary = \App\Support\DocumentSummaryPresenter::fromRecord($invoice, $invoice->customer, ['company_name' => 'Test Solar', 'bank_name' => 'Test Bank']);
        $html = view('pdfbuilder.partials.invoice-body', array_merge($summary, [
            'estimate' => $invoice, 'companySettings' => [], 'summaryHasBank' => true,
            'summaryHasQr' => false, 'summaryHasComment' => false,
        ]))->render();
        foreach (['Billing Address', 'Shipping Address', 'Item &amp; Description', 'Bank Details',
            'Total Invoice Amount in Words', 'Authorised Signatory', '008541', '236.00', '276.00',
            'Invoice-specific terms', 'Rupees Two Hundred Seventy Six Only', "Subsidy amount to be credited to the client's account."] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('Subsidy (₹)', $html);
        $this->assertStringNotContainsString('-20.00', $html);
        $this->assertSame(2, substr_count($html, 'Customer Tax No.: 27ABCDE1234F1Z5'));
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML('<html><meta charset="UTF-8"><body>'.$html.'</body></html>')->setPaper('a4');
        $this->assertStringStartsWith('%PDF-', $pdf->output());
        $this->assertSame(1, $pdf->getDomPDF()->getCanvas()->get_page_count());
        foreach (['invoice', 'estimate'] as $documentKind) {
            $viewHtml = view('crm.partials.document-summary-view', [
                'documentSummary' => $summary, $documentKind => $invoice,
            ])->render();
            $this->assertStringContainsString('Billing Address', $viewHtml);
            $this->assertStringContainsString('Shipping Address', $viewHtml);
            $this->assertStringContainsString('276.00', $viewHtml);
            if ($documentKind === 'invoice') {
                $this->assertStringContainsString('Subsidy (for information)', $viewHtml);
                $this->assertSame(2, substr_count($viewHtml, 'Customer Tax No.: 27ABCDE1234F1Z5'));
            }
        }
    }

    public function test_base_price_invoice_shows_customer_tax_number_after_both_addresses(): void
    {
        $invoice = $this->store(['price_mode' => 'base', 'price' => 315000, 'global_tax_rate' => 18]);
        $invoice->customer->address = 'Billing Street';
        $invoice->customer->shipping_address = 'Shipping Street';
        $invoice->customer->tax_number = '27ABCDE1234F1Z5';
        $company = ['company_tax_id' => 'SELLER-TAX'];
        $summary = \App\Support\DocumentSummaryPresenter::fromRecord($invoice, $invoice->customer, $company);
        $view = view('crm.partials.document-summary-view', ['invoice' => $invoice, 'documentSummary' => $summary])->render();
        $pixel = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=';
        $pdfHtml = view('pdfbuilder.pdf', [
            'estimate' => $invoice, 'estimate_no' => $invoice->invoice_no, 'invoiceOnly' => true,
            'companySettings' => $company, 'companyLogoPath' => $pixel, 'header_image' => $pixel,
            'profileUser' => auth()->user(),
        ])->render();

        foreach ([$view, $pdfHtml] as $html) {
            $this->assertMatchesRegularExpression('/Billing Street\s*<br>Customer Tax No\.: 27ABCDE1234F1Z5/', $html);
            $this->assertMatchesRegularExpression('/Shipping Street\s*<br>Customer Tax No\.: 27ABCDE1234F1Z5/', $html);
        }
        $this->assertStringContainsString('<strong>GSTIN:</strong> SELLER-TAX', $pdfHtml);
    }

    public function test_table_display_choices_persist_and_reflow_without_changing_totals(): void
    {
        $choices = array_fill_keys(array_keys(\App\Support\InvoiceTableDisplay::OPTIONS), false);
        $invoice = $this->store(['table_display' => $choices]);
        $this->assertSame($choices, $invoice->table_display);
        $render = function () use ($invoice) {
            $invoice->refresh();
            $summary = \App\Support\DocumentSummaryPresenter::fromRecord($invoice, $invoice->customer, []);
            return view('pdfbuilder.partials.invoice-body', array_merge($summary, [
                'estimate' => $invoice, 'companySettings' => [], 'summaryHasBank' => false,
                'summaryHasQr' => false, 'summaryHasComment' => false,
            ]))->render();
        };
        $html = $render();
        $dom = new \DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        $tablePath = '//table[contains(@class,"items")]';
        $this->assertSame(1, $xpath->query($tablePath . '//thead/tr/th')->length);
        $this->assertSame(1, $xpath->query($tablePath . '//tbody/tr/td')->length);
        $this->assertStringContainsString('width:100.0000%', $html);
        $this->assertStringNotContainsString('HSN/SAC:', $html);
        $this->assertStringNotContainsString('Custom panel description', $html);
        $this->assertStringNotContainsString('9.00%', $html);
        $this->assertStringContainsString('Panel', $html);
        $this->assertStringContainsString('276.00', $html);
        $amount = $invoice->amount;

        // Existing clients that omit display settings must preserve the saved choices.
        $response = Invoice::withoutEvents(fn () => app(InvoiceController::class)->update(new Request($this->payload()), $invoice));
        $this->assertSame(200, $response->status());
        $this->assertSame($choices, $invoice->fresh()->table_display);
        $choices['hsn'] = $choices['taxes'] = true;
        $response = Invoice::withoutEvents(fn () => app(InvoiceController::class)->update(new Request($this->payload(['table_display' => $choices])), $invoice));
        $this->assertSame(200, $response->status());
        $this->assertSame($choices, $invoice->fresh()->table_display);
        $this->assertSame($amount, $invoice->fresh()->amount);
        $html = $render();
        $this->assertStringContainsString('HSN/SAC: 008541', $html);
        $this->assertStringContainsString('9.00%', $html);
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4');
        $this->assertStringStartsWith('%PDF-', $pdf->output());
    }

    public function test_invalid_table_display_options_are_rejected(): void
    {
        foreach ([['hsn' => 'invalid'], ['unknown' => true]] as $choices) {
            $response = app(InvoiceController::class)->store(new Request($this->payload(['table_display' => $choices])));
            $this->assertSame(422, $response->status());
        }
        $this->assertSame(0, Invoice::count());
    }

    public function test_bank_quote_pdf_contains_only_the_quotation_summary(): void
    {
        $invoice = $this->store();
        $quote = new \App\Models\Estimate();
        $quote->setRawAttributes($invoice->getAttributes());
        $quote->type = 'bank quote';
        $quote->estimate_no = 'BQ-001';
        $quote->estimate_date = '2026-11-02';
        $quote->setRelation('customer', $invoice->customer);
        $pixel = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=';
        foreach (['bom', 'base'] as $mode) {
            $quote->price_mode = $mode;
            $html = view('pdfbuilder.pdf', [
                'estimate' => $quote, 'estimate_no' => 'BQ-001', 'invoiceOnly' => true, 'bankQuoteOnly' => true,
                'companySettings' => ['company_name' => 'Test Solar'], 'companyLogoPath' => $pixel,
                'header_image' => $pixel, 'profileUser' => auth()->user(),
            ])->render();
            $this->assertStringContainsString('BANK QUOTATION', $html);
            $this->assertStringContainsString('Quotation No.', $html);
            $this->assertStringContainsString('Billing Address', $html);
            $this->assertStringNotContainsString('alt="Header Image"', $html);
            $this->assertStringNotContainsStringIgnoringCase('subsidy', $html);
            if ($mode === 'bom') {
                $this->assertStringContainsString('Total Payable (₹): 276.00', $html);
            }
            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4');
            $this->assertStringStartsWith('%PDF-', $pdf->output());
            $this->assertSame(1, $pdf->getDomPDF()->getCanvas()->get_page_count());
        }
    }

    public function test_price_suggestions_are_calculated_by_capacity_and_do_not_save_an_invoice(): void
    {
        foreach ([10 => [300000, 400000, 450000], 3 => [90000, 120000, 135000]] as $kw => $expected) {
            $response = app(InvoiceController::class)->priceSuggestions(new Request(['quantity' => $kw]));
            $this->assertSame($expected, array_column($response->getData(true)['suggestions'], 'price'));
        }
        $response = app(InvoiceController::class)->priceSuggestions(new Request(['quantity' => 2.5]));
        $this->assertSame([75000, 100000, 112500], array_column($response->getData(true)['suggestions'], 'price'));
        $this->assertSame(0, Invoice::count());
        $route = app('router')->getRoutes()->match(Request::create('/api/invoices/price-suggestions', 'GET'));
        $this->assertSame('priceSuggestions', $route->getActionMethod());
    }

    public function test_price_suggestions_reject_invalid_capacity(): void
    {
        foreach ([0, -1, 'invalid'] as $quantity) {
            try {
                app(InvoiceController::class)->priceSuggestions(new Request(['quantity' => $quantity]));
                $this->fail('Invalid capacity was accepted');
            } catch (\Illuminate\Validation\ValidationException $e) {
                $this->assertArrayHasKey('quantity', $e->errors());
            }
        }
    }

    public function test_bom_mode_saves_all_details_and_row_taxes_without_adding_base_price(): void
    {
        $invoice = $this->store(['price' => 9999]);
        $this->assertEquals(0, $invoice->price);
        $this->assertEquals(250, $invoice->total);
        $this->assertEquals(36, $invoice->gst_amount);
        $this->assertEquals(276, $invoice->amount);
        $this->assertSame('bom', $invoice->price_mode);
        $this->assertSame('REF-001', $invoice->reference_no);
        $this->assertSame('Invoice-specific terms', $invoice->terms_conditions);
        $this->assertSame('Custom specifications', $invoice->bom_specifications[7]['technical']);
        $this->assertSame('008541', $invoice->product_name[0]['hsn_sac']);
        $this->assertSame('Custom panel description', $invoice->product_name[0]['description']);
        $this->assertSame('550 W', $invoice->product_name[0]['capacity']);
        $this->assertCount(2, $invoice->gst_breakdown['groups'][0]['lines']);
    }

    public function test_edit_switches_to_base_pricing_and_retains_updated_fields_on_reload(): void
    {
        $invoice = $this->store();
        $request = new Request($this->payload(['price_mode' => 'base', 'price' => 1000,
            'global_tax_rate' => 18, 'reference_no' => 'REF-002', 'terms_conditions' => 'Updated terms',
            'update_template_comment' => 1, 'comment' => 'Updated template comment']));
        $response = Invoice::withoutEvents(fn () => app(InvoiceController::class)->update($request, $invoice));
        $this->assertSame(200, $response->status(), $response->getContent());
        $invoice->refresh();
        $this->assertSame('base', $invoice->price_mode);
        $this->assertEquals(1050, $invoice->total);
        $this->assertEquals(189, $invoice->gst_amount);
        $this->assertEquals(1229, $invoice->amount);
        $this->assertEquals(0, $invoice->product_name[0]['price']);
        $this->assertEquals(0, $invoice->product_name[0]['tax_rate']);
        $this->assertSame('REF-002', $invoice->reference_no);
        $this->assertSame('Updated terms', $invoice->terms_conditions);
        $this->assertSame('Updated template comment', PdfBuilderForm::find(1)->form_data['estimate_comment']['content']);
    }

    public function test_base_mode_create_and_disabled_tax_match_the_form_totals(): void
    {
        $invoice = $this->store(['price_mode' => 'base', 'price' => 1000, 'global_tax_rate' => 18, 'apply_gst' => 0]);
        $this->assertEquals(1050, $invoice->total);
        $this->assertEquals(0, $invoice->gst_amount);
        $this->assertEquals(1040, $invoice->amount);
        $this->assertNull($invoice->gst_breakdown);
    }

    public function test_finance_protection_rejects_total_changes_and_rolls_back_new_fields(): void
    {
        $invoice = $this->store();
        DB::table('invoice_finance_plans')->insert(['invoice_id' => $invoice->id]);
        $response = Invoice::withoutEvents(fn () => app(InvoiceController::class)->update(new Request(
            $this->payload(['discount' => 100, 'reference_no' => 'Must not save'])
        ), $invoice));
        $this->assertSame(422, $response->status());
        $this->assertEquals(276, $invoice->fresh()->amount);
        $this->assertSame('REF-001', $invoice->fresh()->reference_no);
        $this->assertSame(0, DB::transactionLevel());
    }

    public function test_legacy_invoice_with_finance_can_be_edited_without_changing_its_booked_amount(): void
    {
        $invoice = $this->store();
        DB::table('invoices')->where('id', $invoice->id)->update(['amount' => 256]);
        DB::table('invoice_finance_plans')->insert(['invoice_id' => $invoice->id]);

        $response = Invoice::withoutEvents(fn () => app(InvoiceController::class)->update(new Request(
            $this->payload(['reference_no' => 'Revised reference'])
        ), $invoice));
        $this->assertSame(200, $response->status(), $response->getContent());
        $this->assertEquals(256, $invoice->fresh()->amount);
        $this->assertSame('Revised reference', $invoice->fresh()->reference_no);
    }

    public function test_missing_bom_does_not_leave_an_open_transaction(): void
    {
        $response = app(InvoiceController::class)->store(new Request($this->payload(['products' => '[]'])));
        $this->assertSame(422, $response->status());
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(0, Invoice::count());
    }

    public function test_invoice_create_and_edit_render_the_estimate_sections_with_invoice_endpoints(): void
    {
        $this->app['view']->getFinder()->prependLocation(base_path('tests/Fixtures/views'));
        view()->share('errors', new ViewErrorBag());
        $invoice = $this->store();
        $bom = new BomProduct(['product_name' => 'Panel', 'price' => 100]);
        $bom->id = 7; $bom->setRelation('categories', collect());
        $otherBom = new BomProduct(['product_name' => 'Inverter', 'price' => 150]);
        $otherBom->id = 8; $otherBom->setRelation('categories', collect());
        $data = ['customers' => collect(), 'bomProducts' => collect([$bom, $otherBom]),
            'categories' => collect(), 'subsidies' => collect(), 'gstTaxes' => collect(),
            'gstRate' => 18, 'estimatePriceMode' => 'bom', 'defaultCurrencyId' => 1, 'invoice' => $invoice,
            'nextInvoiceNumber' => \App\Support\DocumentNumber::next('invoice', lockForUpdate: false)];
        foreach (['create', 'edit'] as $mode) {
            $html = view('crm.invoices.'.$mode, $data)->render();
            $dom = new \DOMDocument();
            @$dom->loadHTML($html);
            $xpath = new \DOMXPath($dom);
            if ($mode === 'edit') {
                $this->assertSame(2, $xpath->query('//*[@id="invoiceBomOptions"]/option')->length);
                $this->assertSame('7', $xpath->evaluate('string(//select[@name="service[]"]/option[@selected]/@value)'));
                $this->assertSame(0, $xpath->query('//select[@name="service[]"]/option[@value="8"]')->length);
            }
            $this->assertSame(
                $mode === 'create' ? 'INV-00002' : 'INV-00001',
                $xpath->evaluate('string(//input[@name="invoice_no" and not(@readonly) and not(@disabled)]/@value)')
            );
            $this->assertSame(1, $xpath->query('//*[@id="invoiceTableDisplay"]')->length);
            $this->assertSame(0, $xpath->query('//*[@id="invoiceTableDisplay"]/ancestor::*[@hidden]')->length);
            $this->assertSame(0, $xpath->query('//*[@name="template_id"]')->length);
            foreach (['Pricing Method', 'Reference#', 'Table display options', 'name="table_display[hsn]"', 'data-price-suggestions-url=', 'HSN/SAC Code', 'Terms &amp; Conditions',
                'invoiceEditBomModal', 'invoiceQuickAddBomModal', 'invoice-form.js', 'name="invoice_name"',
                'name="invoice_date"', 'name="bom_specifications[7][technical]"'] as $section) {
                $this->assertTrue(str_contains($html, $section), $mode . ' form is missing: ' . $section);
            }
            $this->assertStringContainsString($mode === 'create' ? 'action="/api/invoices"' : 'action="/api/invoices/'.$invoice->id.'"', $html);
            $this->assertStringNotContainsString('name="estimate_name"', $html);
            $this->assertStringNotContainsString('action="/api/estimates', $html);
        }
    }
}
