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

    <p><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager">Back to {$zone.name|escape}</a></p>
    <h2>Copy the records of {$zone.name|escape}</h2>
    <p>We ask the internet which records your domain has today, so that you can add them here before you change its nameservers. That keeps your website and email working.</p>
    <p><strong>We cannot find every record.</strong> DNS gives no full list, so we ask for the common names. If your current DNS company can export a file, <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import&amp;zone={$zone.id|escape}#dns-manager">import that file</a> instead. Otherwise compare the result with their list.</p>

    {if !$can_look}
        <div class="alert alert-warning">We cannot look records up right now. Import a file, or add the records by hand.</div>
    {else}
        <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-scan#dns-manager">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="zone_id" value="{$zone.id|escape}">
            <button type="submit" class="btn {if $scanned}btn-default{else}btn-primary{/if}">{if $scanned}Look again{else}Find my records{/if}</button>
            <p class="dnsm-help">This can take about ten seconds.</p>
        </form>
    {/if}

    {if $scanned}
    <section class="dnsm-section" aria-labelledby="dnsm-found">
        <h3 id="dnsm-found">What we found</h3>
        {if $rows|@count == 0}
            <p>{if $answered}We found no records for this domain. If it is in use, add its records by hand or import a file.{else}We got no answer. Try again in a minute, add the records by hand, or import a file.{/if}</p>
        {else}
            {if !$complete}<div class="alert alert-warning">We did not get an answer for every name we asked about, so more may be missing than usual.</div>{/if}
            <p>If your website uses a protection service such as Cloudflare, the addresses below can be theirs and not your server's. Ask your web host for the right ones.</p>
            <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-scan-add#dns-manager">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="zone_id" value="{$zone.id|escape}">
                <table class="table" role="table" aria-labelledby="dnsm-found">
                    <thead role="rowgroup">
                        <tr role="row">
                            <th role="columnheader" scope="col">Add</th>
                            <th role="columnheader" scope="col">Type</th>
                            <th role="columnheader" scope="col" class="dnsm-name">Name</th>
                            <th role="columnheader" scope="col">Value</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                    {foreach $rows as $r}
                        <tr role="row">
                            <td role="cell" data-label="Add">
                                {if $r.state == 'new' || $r.state == 'differs'}
                                    <input type="checkbox" class="dnsm-tick" name="pick[]" value="{$r.id|escape}"{if $r.state == 'new'} checked{/if} aria-label="Add {$r.type|escape} record {$r.host|escape}, {$r.content|escape}">
                                {else}No{/if}
                            </td>
                            <td role="cell" data-label="Type">{$r.type|escape}</td>
                            <td role="cell" data-label="Name" class="dnsm-mono">{$r.host|escape}</td>
                            <td role="cell" data-label="Value"><span class="dnsm-mono">{$r.content|escape}</span>
                                {if $r.type == 'MX' || $r.type == 'SRV'}<div class="dnsm-help">Priority {$r.priority|escape}</div>{/if}
                                {if $r.why}<div class="dnsm-help">{$r.why|escape}</div>{/if}
                            </td>
                        </tr>
                    {/foreach}
                    </tbody>
                </table>
                {if $ready > 0}
                    <div class="dnsm-actions dnsm-submit"><button type="submit" class="btn btn-primary">Add the ticked records</button></div>
                {else}
                    <p>There is nothing left to add. Next, <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=nameservers&amp;zone={$zone.id|escape}#dns-manager">change the nameservers</a>.</p>
                {/if}
            </form>
        {/if}
    </section>
    {/if}

<script>{$ui_js nofilter}</script>
</div>
