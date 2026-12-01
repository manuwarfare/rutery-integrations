<div class="rutery-delivery-contact">
    <div class="form-group mb-0">
        <label for="rutery_delivery_phone">
            {l s='Contact phone for this delivery' mod='rutery'}
            <span class="text-danger" aria-hidden="true">*</span>
            <span class="sr-only">{l s='Required' mod='rutery'}</span>
        </label>
        <input
            class="form-control"
            type="tel"
            id="rutery_delivery_phone"
            name="rutery_delivery_phone"
            value="{$rutery_delivery_phone_value|escape:'htmlall':'UTF-8'}"
            autocomplete="tel"
            inputmode="tel"
            aria-required="true"
            aria-describedby="rutery_delivery_phone_help"
        >
        <small class="form-text text-muted" id="rutery_delivery_phone_help">
            {l s='Required only when Rutery Delivery is selected. The number will be used by the courier to contact the recipient.' mod='rutery'}
        </small>
    </div>
</div>
