const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('public/js/invoice-form.js', 'utf8');
const init = source.slice(source.indexOf('    function initDocumentForm('), source.indexOf('    function applyEstimatePriceMode('));
const feedback = source.slice(source.indexOf('    function showSaveError('), source.indexOf('    function showErrors('));

function editForm({ valid = true } = {}) {
    const config = { formSelector: '.ajax-invoice-form', nameField: 'invoice_name', defaultRedirect: '/invoices' };
    const error = { hidden: true, scrollIntoView() {} };
    const button = {
        data() {},
        html() { return 'Update'; },
        prop(_, disabled) { this.disabled = disabled; return this; },
    };
    const requests = [];
    const form = {
        classList: { add() {} },
        addEventListener(_, callback) { this.submit = callback; },
        querySelector() { return error; },
        find() { return button; },
        attr() { return '/api/invoices/16'; },
    };
    const jquery = value => value === form ? form : {
        off() { return this; },
        on() {},
        attr() {},
    };
    jquery.ajax = request => requests.push(request);
    const window = { location: { href: '/invoices/16/edit' } };
    const context = {
        $: jquery, window, documentFormInitialized: false, document: {
            querySelector: () => form,
            getElementById: () => null,
        },
        FormData: class extends Map {
            constructor() {
                super([['_method', 'PUT'], ['invoice_no', 'INV-00007'], ['service[]', '63']]);
            }
        },
        resolveDocumentFormConfig: () => config,
        getActiveDocumentFormConfig: () => config,
        getDocumentPriceMode: () => 'bom',
        getSelectedTaxBreakdown: () => ({ totalRate: 0 }),
        collectBomData: () => [{ product_id: '63', quantity: 19 }],
        runExactValidation: () => valid,
    };
    for (const fn of ['initBomHandlers', 'initCalculations', 'initEstimateSuggestions', 'initQuickAddBom',
        'initDocumentNameFromCustomer', 'initTemplateCommentAutofill', 'initEstimatePriceModeSelector',
        'applyEstimatePriceMode', 'clearErrors', 'showErrors']) {
        context[fn] = () => {};
    }
    vm.runInNewContext(init + feedback + 'initDocumentForm();', context);
    form.submit({ preventDefault() {} });
    return { requests, window, error, button };
}

test('invoice edit submits the selected BOM and redirects after saving', () => {
    const { requests, window } = editForm();
    assert.equal(requests.length, 1);
    const [request] = requests;
    assert.equal(request.url, '/api/invoices/16');
    assert.equal(request.data.get('_method'), 'PUT');
    assert.equal(request.data.get('invoice_no'), 'INV-00007');
    assert.deepEqual(JSON.parse(request.data.get('products')), [{ product_id: '63', quantity: 19 }]);
    request.success({ success: true, redirect: '/invoices' });
    assert.equal(window.location.href, '/invoices');
});

test('invoice edit shows a server validation error without a matching form field', () => {
    const { requests, window, error, button } = editForm();
    const [request] = requests;
    request.error({ status: 422, responseJSON: { errors: { amount: ['The invoice total is locked.'] } } });
    request.complete();
    assert.equal(error.hidden, false);
    assert.equal(error.textContent, 'The invoice total is locked.');
    assert.equal(window.location.href, '/invoices/16/edit');
    assert.equal(button.disabled, false);
});

test('invoice edit shows a message when local validation blocks submission', () => {
    const { requests, error } = editForm({ valid: false });
    assert.equal(requests.length, 0);
    assert.equal(error.hidden, false);
    assert.match(error.textContent, /highlighted invoice fields/);
});
