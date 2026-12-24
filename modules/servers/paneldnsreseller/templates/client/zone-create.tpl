<div class="dnsm" id="dns-manager">
<style>{$ui_css nofilter}</style>

    {* The navigation is repeated in every page: include paths inside a WHMCS module are fragile. *}
    <nav class="dnsm-nav" aria-label="DNS">
        <ul class="nav nav-tabs">
            <li class="nav-item"><a class="nav-link" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}">Service</a></li>
            <li class="nav-item active"><a class="nav-link active" aria-current="page" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager">Domains</a></li>
            <li class="nav-item"><a class="nav-link" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import#dns-manager">Import</a></li>
        </ul>
    </nav>

    {if $flash}
        <div class="alert alert-{if $flash.type == 'success'}success{elseif $flash.type == 'warning'}warning{elseif $flash.type == 'info'}info{else}danger{/if}"
             role="{if $flash.type == 'error'}alert{else}status{/if}" tabindex="-1" data-dnsm-message>{$flash.msg|escape}</div>
    {/if}

    <h2>Add a domain</h2>

    {if $at_limit}
        <div class="alert alert-info">You've used all {$zones_limit|escape} domains in your plan. {if isset($packagesupgrade) && $packagesupgrade}<a class="alert-link" href="upgrade.php?type=package&amp;id={$service_id|escape}">Upgrade to add more</a>.{else}Contact us if you need more.{/if}</div>
    {else}
        {if $available|@count > 0}
            <p>Choose one of the domains on your account.</p>
            <ul class="dnsm-list">
            {foreach $available as $domain}
                <li>
                    <span>{$domain|escape}</span>
                    <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-zone-create#dns-manager">
                        <input type="hidden" name="csrf" value="{$csrf|escape}">
                        {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
                        <input type="hidden" name="name" value="{$domain|escape}">
                        <button type="submit" class="btn btn-default btn-sm" aria-label="Add {$domain|escape}">Add</button>
                    </form>
                </li>
            {/foreach}
            </ul>
        {elseif !$show_input}
            <p>Every active domain on your account is already here. To add another, register or transfer it first.</p>
        {/if}

        {if $show_input}
            <section {if $available|@count > 0}class="dnsm-section"{/if}>
                <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-zone-create#dns-manager">
                    <input type="hidden" name="csrf" value="{$csrf|escape}">
                    {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
                    <div class="form-group">
                        <label for="dnsm-domain">{if $available|@count > 0}Or enter a domain{else}Domain{/if}</label>
                        <input type="text" class="form-control" id="dnsm-domain" name="name" value="{$name|escape}" required maxlength="253"
                               autocapitalize="none" autocomplete="off" spellcheck="false" aria-describedby="dnsm-domain-help">
                        <p class="dnsm-help" id="dnsm-domain-help">Enter your domain, like example.com (without www){if !$any_name}. It must be active on your account{/if}.</p>
                    </div>
                    <div class="dnsm-actions dnsm-submit">
                        <button type="submit" class="btn btn-primary">Add domain</button>
                    </div>
                </form>
            </section>
        {/if}
    {/if}

    <p class="dnsm-section"><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager">Back to your domains</a></p>

<script>{$ui_js nofilter}</script>
</div>
