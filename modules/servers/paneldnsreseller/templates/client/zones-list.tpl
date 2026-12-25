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
        <div class="dnsm-hero-text">
            <div class="dnsm-title"><h2>{$dns_t.your_domains|escape}</h2></div>
            {if !$error && $zones_limit > 0}
                <div class="dnsm-use"><span class="dnsm-help">{$dns_t.domains_used_of|replace:':used':$zones_total|replace:':limit':$zones_limit|escape}</span>
                    <progress max="{$zones_limit|escape}" value="{$zones_total|escape}"{if $at_limit} data-s="warn"{/if} aria-hidden="true"></progress></div>
            {/if}
        </div>
        {if !$error && !$at_limit}
            <div class="dnsm-actions"><a class="btn btn-primary" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-create#dns-manager"><span class="dnsm-i dnsm-i-plus" aria-hidden="true"></span>{$dns_t.add_domain|escape}</a></div>
        {/if}
    </div></div>

    {if $error}
        <div class="alert alert-danger" role="alert">
            <p>{$error|escape}</p>
            <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager"><span class="dnsm-i dnsm-i-sync" aria-hidden="true"></span>{$dns_t.try_again|escape}</a>
        </div>
    {else}
        {if $at_limit}
            <div class="alert alert-info">{$dns_t.limit_reached|replace:':limit':$zones_limit|escape} {if isset($packagesupgrade) && $packagesupgrade}<a class="alert-link" href="upgrade.php?type=package&amp;id={$service_id|escape}">{$dns_t.upgrade|escape}</a>{else}{$dns_t.limit_contact|escape}{/if}</div>
        {/if}

        {* SEARCH-01: a plain GET form, so it works without JavaScript. *}
        {if $show_search}
            <form method="get" action="clientarea.php#dns-manager" role="search" class="dnsm-search">
                <input type="hidden" name="action" value="productdetails">
                <input type="hidden" name="id" value="{$service_id|escape}">
                <input type="hidden" name="customAction" value="zones">
                <div class="dnsm-search-text">
                    <label for="dnsm-q">{$dns_t.find_domain|escape}</label>
                    <input type="search" class="form-control" id="dnsm-q" name="dnsq" value="{$dns_search|escape}" maxlength="100" autocapitalize="none" spellcheck="false">
                </div>
                <button type="submit" class="btn btn-default"><span class="dnsm-i dnsm-i-search" aria-hidden="true"></span>{$dns_t.search|escape}</button>
            </form>
            {if $dns_search}
                <p role="status">{if $zones_total == 1}{$dns_t.one_domain_found|escape}{else}{$dns_t.domains_found|replace:':count':$zones_total|escape}{/if} <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager">{$dns_t.show_all|escape}</a></p>
            {/if}
        {/if}

        {if $zones|@count == 0}
            <div class="dnsm-empty">
                <span class="dnsm-tile dnsm-tile-s" aria-hidden="true"><span class="dnsm-i {if $dns_search}dnsm-i-search{else}dnsm-i-globe{/if}"></span></span>
                <p>{if $dns_search}{$dns_t.search_no_domains|escape}{elseif $pager.page > 1}{$dns_t.page_no_domains|escape}{else}{$dns_t.no_domains|escape}{/if}</p>
            </div>
        {else}
            <table class="table" role="table" aria-label="{$dns_t.your_domains|escape}">
                <thead role="rowgroup">
                    <tr role="row">
                        <th role="columnheader" scope="col">{$dns_t.domain|escape}</th>
                        <th role="columnheader" scope="col">{$dns_t.status|escape}</th>
                        <th role="columnheader" scope="col">{$dns_t.last_checked|escape}</th>
                        <th role="columnheader" scope="col" class="dnsm-actions-cell">{$dns_t.actions|escape}</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                {foreach $zones as $zone}
                    <tr role="row">
                        <td role="cell" data-label="{$dns_t.domain|escape}" data-plain>
                            <a class="dnsm-host" style="font-size:1.08em" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager">{$zone.name|escape}</a>
                        </td>
                        <td role="cell" data-label="{$dns_t.status|escape}" data-plain>
                            {if !$zone.live}
                                <span class="dnsm-pill" data-s="warn">{$dns_t.not_live|escape}</span><div class="dnsm-help">{$dns_t.not_live_help|escape}</div>
                            {else}
                                <span class="dnsm-pill" data-s="{$zone.state.tone|escape}">{$zone.state.label|escape}</span>{if $zone.state.help}<div class="dnsm-help">{$zone.state.help|escape}</div>{/if}
                            {/if}
                        </td>
                        <td role="cell" data-label="{$dns_t.last_checked|escape}">{if $zone.last_checked}<span class="dnsm-date">{$zone.last_checked|escape}</span>{else}<span class="dnsm-dim">{$dns_t.not_yet|escape}</span>{/if}</td>
                        <td role="cell" class="dnsm-actions-cell">
                            <div class="dnsm-actions">
                                <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager" aria-label="{$dns_t.manage_name|replace:':name':$zone.name|escape}">{$dns_t.manage|escape}<span class="dnsm-i dnsm-i-arrow" aria-hidden="true"></span></a>
                                <a class="btn btn-sm dnsm-quiet" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-delete&amp;zone={$zone.id|escape}#dns-manager" aria-label="{$dns_t.delete_name|replace:':name':$zone.name|escape}"><span class="dnsm-i dnsm-i-trash" aria-hidden="true"></span>{$dns_t.delete|escape}</a>
                            </div>
                        </td>
                    </tr>
                {/foreach}
                </tbody>
            </table>
        {/if}
        {if $pager.pages > 1}
            <nav class="dnsm-pager" aria-label="{$dns_t.domain_pages|escape}">
                {if $pager.prev}<a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones&amp;dnsq={$dns_search|escape:'url'}&amp;dnspage={$pager.prev|escape}#dns-manager">{$dns_t.previous|escape}</a>{/if}
                <span class="dnsm-num">{$dns_t.page_of|replace:':pages':$pager.pages|replace:':page':$pager.page|escape}</span>
                {if $pager.next}<a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones&amp;dnsq={$dns_search|escape:'url'}&amp;dnspage={$pager.next|escape}#dns-manager">{$dns_t.next|escape}</a>{/if}
            </nav>
        {/if}

        {if !$at_limit && $available|@count > 0}
            <section class="dnsm-section" aria-labelledby="dnsm-available">
                <h3 id="dnsm-available">{$dns_t.other_domains|escape}</h3>
                <p>{$dns_t.other_domains_help|escape}</p>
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
            </section>
        {/if}
    {/if}

<script>{$ui_js nofilter}</script>
</div>
