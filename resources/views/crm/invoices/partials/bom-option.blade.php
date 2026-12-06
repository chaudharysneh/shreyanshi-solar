<option value="{{ $bom->id }}"
    data-name="{{ $bom->product_name }}"
    data-hsn="{{ $bom->hsn_sac ?? "" }}"
    data-desc="{{ $bom->description ?? '' }}"
    data-categories='{{ json_encode($bom->categories->pluck('name')->toArray()) }}'
    data-price="{{ $bom->price ?? 0 }}"
    data-meter="{{ $bom->meter ?? '' }}"
    data-nos="{{ $bom->nos ?? '' }}"
    data-tax-rate="{{ $bom->tax_rate ?? 0 }}"
    @selected($selected ?? false)>
    {{ $bom->product_name }}
</option>
