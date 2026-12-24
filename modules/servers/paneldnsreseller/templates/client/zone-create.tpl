<div class="dnsm" id="dns-manager" lang="{$dns_t.html_lang|escape}">
<style>{$ui_css nofilter}</style>

    {* The navigation is repeated in every page: include paths inside a WHMCS module are fragile. *}
    <nav class="dnsm-nav" aria-label="{$dns_t.nav_label|escape}">
        <ul class="nav nav-tabs">
            <li class="nav-item"><a class="nav-link" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}">{$dns_t.nav_service|escape}</a></li>
            <li class="nav-item active"><a class="nav-link active" aria-current="page" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager">{$dns_t.nav_domains|escape}</a></li>
            <li class="nav-item"><a class="nav-link" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import#dns-manager">{$dns_t.nav_import|escape}</a></li>
        </ul>
    </nav>

    {if $flash}
        <div class="alert alert-{if $flash.type == 'success'}success{elseif $flash.type == 'warning'}warning{elseif $flash.type == 'info'}info{else}danger{/if}"
             role="{if $flash.type == 'error'}alert{else}status{/if}" tabindex="-1" data-dnsm-message>{$flash.msg|escape}</div>
    {/if}

    <h2>{$dns_t.add_domain|escape}</h2>

    {if $at_limit}
        <div class="alert alert-info">{$dns_t.limit_reached|replace:':limit':$zones_limit|escape} {if isset($packagesupgrade) && $packagesupgrade}<a class="alert-link" href="upgrade.php?type=package&amp;id={$service_id|escape}">{$dns_t.upgrade|escape}</a>{else}{$dns_t.limit_contact|escape}{/if}</div>
    {else}
        {if $available|@count > 0}
            <p>{$dns_t.choose_domain|escape}</p>
            <ul class="dnsm-list">
            {foreach $available as $domain}
                <li>
                    <span>{$domain|escape}</span>
                    <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-zone-create#dns-manager">
                        <input type="hidden" name="csrf" value="{$csrf|escape}">
                        {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
                        <input type="hidden" name="name" value="{$domain|escape}">
                        <button type="submit" class="btn btn-default btn-sm" aria-label="{$dns_t.add_name|replace:':name':$domain|escape}">{$dns_t.add|escape}</button>
                    </form>
                </li>
            {/foreach}
            </ul>
        {elseif !$show_input}
            <p>{$dns_t.all_here|escape}</p>
        {/if}

        {if $show_input}
            <section {if $available|@count > 0}class="dnsm-section"{/if}>
                <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-zone-create#dns-manager">
                    <input type="hidden" name="csrf" value="{$csrf|escape}">
                    {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
                    <div class="form-group">
                        <label for="dnsm-domain">{if $available|@count > 0}{$dns_t.or_enter|escape}{else}{$dns_t.domain|escape}{/if}</label>
                        <input type="text" class="form-control" id="dnsm-domain" name="name" value="{$name|escape}" required maxlength="253"
                               autocapitalize="none" autocomplete="off" spellcheck="false" aria-describedby="dnsm-domain-help">
                        <p class="dnsm-help" id="dnsm-domain-help">{if $any_name}{$dns_t.domain_help|escape}{else}{$dns_t.domain_help_own|escape}{/if}</p>
                    </div>
                    <div class="dnsm-actions dnsm-submit">
                        <button type="submit" class="btn btn-primary">{$dns_t.add_domain_button|escape}</button>
                    </div>
                </form>
            </section>
        {/if}
    {/if}

    <p class="dnsm-section"><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager">{$dns_t.back_to_domains|escape}</a></p>

<script>{$ui_js nofilter}</script>
</div>
