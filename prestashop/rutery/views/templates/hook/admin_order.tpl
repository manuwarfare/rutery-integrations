<div class="panel">
    <h3><i class="icon-truck"></i> {l s='Rutery delivery' mod='rutery'}</h3>
    <p>
        <strong>{l s='Delivery status:' mod='rutery'}</strong>
        <span class="label label-info">{$rutery_status_label|escape:'htmlall':'UTF-8'}</span>
    </p>
    {if $rutery_order_id}
        <p><strong>{l s='Rutery order:' mod='rutery'}</strong> #{$rutery_order_id|intval}</p>
    {/if}
    {if $rutery_last_sync}
        <p><strong>{l s='Last Rutery update:' mod='rutery'}</strong> {$rutery_last_sync|escape:'htmlall':'UTF-8'}</p>
    {/if}
    {if $rutery_tracking_url}
        <p><a class="btn btn-default" href="{$rutery_tracking_url|escape:'htmlall':'UTF-8'}" target="_blank" rel="noopener noreferrer">
            <i class="icon-external-link"></i> {l s='Open Rutery tracking' mod='rutery'}
        </a></p>
    {/if}
    {if $rutery_retry_result === 'success'}
        <div class="alert alert-success">
            {l s='Rutery delivery was created successfully.' mod='rutery'}
        </div>
    {elseif $rutery_retry_result === 'failed'}
        <div class="alert alert-danger">
            {l s='The retry was executed, but Rutery delivery was not created. Review the recorded error below, correct the order data and retry.' mod='rutery'}
        </div>
    {elseif $rutery_retry_result === 'not_eligible'}
        <div class="alert alert-warning">
            {l s='The retry was not eligible. The order must use Rutery Delivery and its current PrestaShop state must be paid, or use the native Cash on Delivery validation state.' mod='rutery'}
        </div>
    {/if}
    {if $rutery_last_error}
        <div class="alert alert-warning">
            <strong>{l s='Rutery handoff needs attention:' mod='rutery'}</strong>
            {$rutery_last_error|escape:'htmlall':'UTF-8'}
        </div>
    {/if}
    {if $rutery_can_retry}
        <form method="post" action="{$rutery_refresh_action|escape:'htmlall':'UTF-8'}" class="mb-2">
            <input type="hidden" name="id_order" value="{$rutery_order_id_local|intval}">
            <button class="btn btn-warning" type="submit" name="submitRuteryRetryOrder">
                <i class="icon-repeat"></i> {l s='Retry Rutery delivery creation' mod='rutery'}
            </button>
        </form>
    {/if}
    {if $rutery_order_id}
        <form method="post" action="{$rutery_refresh_action|escape:'htmlall':'UTF-8'}">
            <input type="hidden" name="id_order" value="{$rutery_order_id_local|intval}">
            <button class="btn btn-default" type="submit" name="submitRuteryRefreshOrderStatus">
                <i class="icon-refresh"></i> {l s='Refresh status from Rutery' mod='rutery'}
            </button>
        </form>
    {/if}
</div>
