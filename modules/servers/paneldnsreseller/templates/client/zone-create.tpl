<div class="dnsm" id="dns-manager" lang="{$dns_t.html_lang|escape}">
<style>{$ui_css nofilter}</style>

    {* The navigation is repeated in every page: include paths inside a WHMCS module are fragile. *}
    <nav class="dnsm-nav" aria-label="{$dns_t.nav_label|escape}">
        <ul>
            <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}"><span class="dnsm-i dnsm-i-home" aria-hidden="true"></span>{$dns_t.nav_service|escape}</a></li>
            <li><a aria-current="page" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager"><span class="dnsm-i dnsm-i-globe" aria-hidden="true"></span>{$dns_t.nav_domains|escape}</a></li>
            <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import#dns-manager"><span class="dnsm-i dnsm-i-up" aria-hidden="true"></span>{$dns_t.nav_import|escape}</a></li>
            <li class="dnsm-last"><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=sso#dns-manager"><span class="dnsm-i dnsm-i-out" aria-hidden="true"></span>{$dns_t.open_portal|escape}</a></li>
        </ul>
    </nav>


    {if $flash}
        <div class="alert alert-{if $flash.type == 'success'}success{elseif $flash.type == 'warning'}warning{elseif $flash.type == 'info'}info{else}danger{/if}"
             role="{if $flash.type == 'error'}alert{else}status{/if}" tabindex="-1" data-dnsm-message>{$flash.msg|escape}</div>
    {/if}


    <div class="dnsm-hero"><div class="dnsm-hero-top">
        <span class="dnsm-tile" aria-hidden="true"><span class="dnsm-i dnsm-i-globe"></span></span>
        <div class="dnsm-hero-text"><div class="dnsm-title"><h2>{$dns_t.add_domain|escape}</h2></div>{if !$at_limit && $available|@count > 0}<p>{$dns_t.choose_domain|escape}</p>{/if}</div>
    </div></div>

    {if $at_limit}
        <div class="alert alert-info">{$dns_t.limit_reached|replace:':limit':$zones_limit|escape} {if isset($packagesupgrade) && $packagesupgrade}<a class="alert-link" href="upgrade.php?type=package&amp;id={$service_id|escape}">{$dns_t.upgrade|escape}</a>{else}{$dns_t.limit_contact|escape}{/if}</div>
    {else}
        {if $available|@count > 0}
            <ul class="dnsm-list">
            {foreach $available as $domain}
                <li>
                    <span class="dnsm-grow dnsm-host">{$domain|escape}</span>
                    <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-zone-create#dns-manager">
                        <input type="hidden" name="csrf" value="{$csrf|escape}">
                        {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
                        <input type="hidden" name="name" value="{$domain|escape}">
                        <button type="submit" class="btn btn-default btn-sm" aria-label="{$dns_t.add_name|replace:':name':$domain|escape}"><span class="dnsm-i dnsm-i-plus" aria-hidden="true"></span>{$dns_t.add|escape}</button>
                    </form>
                </li>
            {/foreach}
            </ul>
        {elseif !$show_input}
            <div class="dnsm-empty"><span class="dnsm-tile dnsm-tile-s" aria-hidden="true"><span class="dnsm-i dnsm-i-globe"></span></span><p>{$dns_t.all_here|escape}</p></div>
        {/if}

        {if $show_input}
            <section class="dnsm-narrow dnsm-panel"{if $available|@count > 0} style="margin-top:20px"{/if}>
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

    <p style="margin:24px 0 0"><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager">{$dns_t.back_to_domains|escape}</a></p>

<script>{$ui_js nofilter}</script>
</div>
