{if $rutery_tracking_url}
<div class="alert alert-info rutery-delivery-tracking">
    <strong>{l s='Rutery delivery status:' mod='rutery'}</strong>
    {$rutery_status_label|escape:'htmlall':'UTF-8'}
    <p class="mt-2">
        <a href="{$rutery_tracking_url|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener noreferrer">
            {l s='Track your delivery with Rutery' mod='rutery'}
        </a>
    </p>
</div>
{/if}
