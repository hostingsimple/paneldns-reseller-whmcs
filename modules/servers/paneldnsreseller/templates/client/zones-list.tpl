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

    <div class="dnsm-head">
        <h2>Your domains</h2>
        {if !$error && !$at_limit}
            <a class="btn btn-primary" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-create#dns-manager">Add a domain</a>
        {/if}
    </div>

    {if $error}
        <div class="alert alert-danger" role="alert">
            <p>{$error|escape}</p>
            <a class="btn btn-default" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager">Try again</a>
        </div>
    {else}
        {if $zones_limit > 0}
            <p>{$zones_total|escape} of {$zones_limit|escape} domains used.</p>
        {/if}
        {if $at_limit}
            <div class="alert alert-info">You've used all {$zones_limit|escape} domains in your plan. {if isset($packagesupgrade) && $packagesupgrade}<a class="alert-link" href="upgrade.php?type=package&amp;id={$service_id|escape}">Upgrade to add more</a>.{else}Contact us if you need more.{/if}</div>
        {/if}

        {* SEARCH-01: a plain GET form, so it works without JavaScript. *}
        {if $show_search}
            <form method="get" action="clientarea.php#dns-manager" role="search" class="dnsm-search">
                <input type="hidden" name="action" value="productdetails">
                <input type="hidden" name="id" value="{$service_id|escape}">
                <input type="hidden" name="customAction" value="zones">
                <div class="dnsm-search-text">
                    <label for="dnsm-q">Find a domain</label>
                    <input type="search" class="form-control" id="dnsm-q" name="dnsq" value="{$dns_search|escape}" maxlength="100" autocapitalize="none" spellcheck="false">
                </div>
                <button type="submit" class="btn btn-default">Search</button>
            </form>
            {if $dns_search}
                <p role="status">{if $zones_total == 1}1 domain found.{else}{$zones_total|escape} domains found.{/if} <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager">Show all</a></p>
            {/if}
        {/if}

        {if $zones|@count == 0}
            <p>{if $dns_search}Check the spelling, or search for a part of the name.{elseif $pager.page > 1}There are no domains on this page.{else}No domains here yet. Add one to control where its website and email point.{/if}</p>
        {else}
            <table class="table" role="table" aria-label="Your domains">
                <thead role="rowgroup">
                    <tr role="row">
                        <th role="columnheader" scope="col">Domain</th>
                        <th role="columnheader" scope="col">Status</th>
                        <th role="columnheader" scope="col">Last checked</th>
                        <th role="columnheader" scope="col" class="dnsm-actions-cell">Actions</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                {foreach $zones as $zone}
                    <tr role="row">
                        <td role="cell" data-label="Domain">
                            <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager"><strong>{$zone.name|escape}</strong></a>
                        </td>
                        <td role="cell" data-label="Status">
                            {if !$zone.live}
                                Not live yet<div class="dnsm-help">It is saved, but does not work yet. If this has not changed by tomorrow, contact support.</div>
                            {else}
                                {$zone.state.label|escape}{if $zone.state.help}<div class="dnsm-help">{$zone.state.help|escape}</div>{/if}
                            {/if}
                        </td>
                        <td role="cell" data-label="Last checked">{if $zone.last_checked}{$zone.last_checked|escape}{else}Not yet{/if}</td>
                        <td role="cell" class="dnsm-actions-cell">
                            <div class="dnsm-actions">
                                <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager" aria-label="Manage {$zone.name|escape}">Manage</a>
                                <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-delete&amp;zone={$zone.id|escape}#dns-manager" aria-label="Delete {$zone.name|escape}">Delete</a>
                            </div>
                        </td>
                    </tr>
                {/foreach}
                </tbody>
            </table>
        {/if}
        {if $pager.pages > 1}
            <nav class="dnsm-pager" aria-label="Pages of domains">
                {if $pager.prev}<a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones&amp;dnsq={$dns_search|escape:'url'}&amp;dnspage={$pager.prev|escape}#dns-manager">Previous</a>{/if}
                <span>Page {$pager.page|escape} of {$pager.pages|escape}</span>
                {if $pager.next}<a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones&amp;dnsq={$dns_search|escape:'url'}&amp;dnspage={$pager.next|escape}#dns-manager">Next</a>{/if}
            </nav>
        {/if}

        {if !$at_limit && $available|@count > 0}
            <section class="dnsm-section" aria-labelledby="dnsm-available">
                <h3 id="dnsm-available">Your other domains</h3>
                <p>These are on your account but not set up here yet.</p>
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
            </section>
        {/if}
    {/if}

<script>{$ui_js nofilter}</script>
</div>
