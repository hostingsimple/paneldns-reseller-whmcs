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

    <p><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager">All domains</a></p>
    <div class="dnsm-head">
        <h2>{$zone.name|escape}</h2>
        <div class="dnsm-actions">
            <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-export&amp;zone={$zone.id|escape}">Download records</a>
            <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import&amp;zone={$zone.id|escape}#dns-manager">Import</a>
            <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-delete&amp;zone={$zone.id|escape}#dns-manager">Delete domain</a>
        </div>
    </div>

    {if !$zone_live}
        <div class="alert alert-warning">This domain is saved but not live yet, so its records do not work. Do not change its nameservers until it is live. If this has not changed by tomorrow, contact support.</div>
    {elseif $nameservers|@count > 0}
        {* NS-CARD-01: where to point this domain, without going back to the overview. *}
        <p>Where you bought your domain, set its nameservers to these:</p>
        <ul class="dnsm-ns dnsm-mono">
            {foreach $nameservers as $ns}<li>{$ns|escape}</li>{/foreach}
        </ul>
    {/if}

    <section class="dnsm-section" aria-labelledby="dnsm-form-title">
        <h3 id="dnsm-form-title">{if $form.record_id}Edit this record{else}Add a record{/if}</h3>
        <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction={if $form.record_id}do-record-update{else}do-record-create{/if}#dns-manager">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="zone_id" value="{$zone.id|escape}">
            {if $form.record_id}<input type="hidden" name="record_id" value="{$form.record_id|escape}">{/if}

            <div class="dnsm-fields">
                <div>
                    <label for="dnsm-type">Type</label>
                    {if $form.type_fixed}
                        {* RECORD-LOCK-01: a type this form does not offer keeps its type. *}
                        <input type="text" class="form-control" id="dnsm-type" name="type" value="{$form.type|escape}" readonly>
                    {else}
                        <select class="form-control custom-select" id="dnsm-type" name="type" aria-describedby="dnsm-type-help">
                            {foreach $types as $type => $help}
                                <option value="{$type|escape}" data-help="{$help|escape}" data-example="{$examples.$type|escape}"{if $type == $form.type} selected{/if}>{$type|escape}</option>
                            {/foreach}
                        </select>
                    {/if}
                </div>
                <div>
                    <label for="dnsm-name">Name</label>
                    <input type="text" class="form-control" id="dnsm-name" name="name" value="{$form.name|escape}" maxlength="253"
                           autocapitalize="none" autocomplete="off" spellcheck="false" aria-describedby="dnsm-name-help">
                    <p class="dnsm-help" id="dnsm-name-help">For example www. Leave empty, or use @, for {$zone.name|escape} itself.</p>
                </div>
                <div>
                    <label for="dnsm-value">Value</label>
                    <input type="text" class="form-control" id="dnsm-value" name="content" value="{$form.content|escape}" required maxlength="4096"
                           autocapitalize="none" autocomplete="off" spellcheck="false" aria-describedby="dnsm-value-help">
                    <p class="dnsm-help" id="dnsm-value-help">{if $form.type_fixed}Change it only if you know this type of record.{else}Example: <span class="dnsm-mono" id="dnsm-example">{$examples[$form.type]|escape}</span>{/if}</p>
                </div>
                {if !$form.type_fixed}
                    <p class="dnsm-help dnsm-wide" id="dnsm-type-help">{$types[$form.type]|escape}</p>
                    <div id="dnsm-priority-field">
                        <label for="dnsm-priority">Priority</label>
                        <input type="number" class="form-control" id="dnsm-priority" name="priority" value="{$form.priority|escape}" min="0" max="65535" inputmode="numeric" aria-describedby="dnsm-priority-help">
                        <p class="dnsm-help" id="dnsm-priority-help">Only for MX and SRV. The lowest number is tried first, for example 10.</p>
                    </div>
                {/if}
            </div>

            <details{if $form.ttl != '3600'} open{/if}>
                <summary>Advanced</summary>
                <div class="form-group">
                    <label for="dnsm-ttl">Time to live (TTL), in seconds</label>
                    <input type="number" class="form-control" id="dnsm-ttl" name="ttl" value="{$form.ttl|escape}" min="60" max="86400" inputmode="numeric" aria-describedby="dnsm-ttl-help">
                    <p class="dnsm-help" id="dnsm-ttl-help">How long others may keep the old value after a change. 3600 is one hour.</p>
                </div>
            </details>

            <div class="dnsm-actions dnsm-submit">
                <button type="submit" class="btn btn-primary">{if $form.record_id}Save record{else}Add record{/if}</button>
                {if $form.record_id}<a class="btn btn-default" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager">Cancel</a>{/if}
            </div>
            <p class="dnsm-help">Changes can take a few hours to reach everyone.</p>
        </form>
    </section>

    <section class="dnsm-section" aria-labelledby="dnsm-records-title">
        <h3 id="dnsm-records-title">Records</h3>
        {if $error}
            <div class="alert alert-danger" role="alert">
                <p>{$error|escape}</p>
                <a class="btn btn-default" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager">Try again</a>
            </div>
        {else}
            <p>{if $records_limit > 0}{$records_total|escape} of {$records_limit|escape} used.{else}{$records_total|escape} in total.{/if}
                {if $records|@count < $records_total}The first {$records|@count} are shown.{/if}</p>
            {if $records|@count == 0}
                <p>No records yet. Add one above.</p>
            {else}
                <table class="table" role="table" aria-labelledby="dnsm-records-title">
                    <thead role="rowgroup">
                        <tr role="row">
                            <th role="columnheader" scope="col">Type</th>
                            <th role="columnheader" scope="col" class="dnsm-name">Name</th>
                            <th role="columnheader" scope="col">Value</th>
                            <th role="columnheader" scope="col" class="dnsm-actions-cell">Actions</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                    {foreach $records as $r}
                        <tr role="row">
                            <td role="cell" data-label="Type">{$r.type|escape}</td>
                            <td role="cell" data-label="Name" class="dnsm-mono">{$r.host|escape}</td>
                            <td role="cell" data-label="Value"><span class="dnsm-mono">{$r.content|escape}</span>{if $r.shows_priority}<div class="dnsm-help">Priority {$r.priority|escape}</div>{/if}</td>
                            <td role="cell" class="dnsm-actions-cell">
                                {if $r.lock}
                                    <span class="dnsm-help">{$r.lock|escape}</span>
                                {else}
                                    <div class="dnsm-actions">
                                        <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}&amp;edit={$r.id|escape}#dns-manager" aria-label="Edit {$r.type|escape} record {$r.host|escape}, {$r.content|escape}">Edit</a>
                                        <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=record-delete&amp;zone={$zone.id|escape}&amp;record={$r.id|escape}#dns-manager" aria-label="Delete {$r.type|escape} record {$r.host|escape}, {$r.content|escape}">Delete</a>
                                    </div>
                                {/if}
                            </td>
                        </tr>
                    {/foreach}
                    </tbody>
                </table>
            {/if}
        {/if}
    </section>

    {* DNSSEC-01: hidden when the domain is on no DNS server, or on one without DNSSEC. *}
    {if $dnssec}
    <section class="dnsm-section" aria-labelledby="dnsm-dnssec-title">
        <h3 id="dnsm-dnssec-title">DNSSEC (advanced)</h3>
        {if $dnssec.disable_pending}
            <p><strong>Waiting for your registrar.</strong> DNSSEC switches off by itself once the DS record is gone there. This can take a day or two.</p>
        {elseif $dnssec.enabled}
            <p>DNSSEC is on.{if $dnssec.last_synced} Last checked {$dnssec.last_synced|escape}.{/if}</p>
            {if $dnssec.ds_records|@count > 0}
                <p>To finish, give this DS record to the company where you bought the domain:</p>
                {foreach $dnssec.ds_records as $ds}<div class="dnsm-ds dnsm-mono">{$ds|escape}</div>{/foreach}
            {else}
                <p>The DS record for your registrar is not ready yet. Look again in a few minutes.</p>
            {/if}
            {* DNSSEC-OFF-01: the registrar's DS record first, or the domain stops working. *}
            <details>
                <summary>Turn DNSSEC off</summary>
                <p>Do this in order, or your domain can stop working:</p>
                <ol>
                    <li>At the company where you bought the domain, remove the DS record.</li>
                    <li>Wait a day, so that the change reaches everyone.</li>
                    <li>Turn DNSSEC off here.</li>
                </ol>
                <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-dnssec-toggle#dns-manager">
                    <input type="hidden" name="csrf" value="{$csrf|escape}">
                    {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
                    <input type="hidden" name="zone_id" value="{$zone.id|escape}">
                    <input type="hidden" name="enable" value="0">
                    <label class="dnsm-check">
                        <input type="checkbox" name="ds_removed" value="1" required>
                        <span>I removed the DS record at my registrar, or never added it.</span>
                    </label>
                    <div class="dnsm-actions dnsm-submit"><button type="submit" class="btn btn-danger">Turn DNSSEC off</button></div>
                </form>
            </details>
        {else}
            <p>DNSSEC lets others check that your DNS answers are genuine. After you turn it on, you add one record at the company where you bought the domain.</p>
            <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-dnssec-toggle#dns-manager">
                <input type="hidden" name="csrf" value="{$csrf|escape}">
                {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
                <input type="hidden" name="zone_id" value="{$zone.id|escape}">
                <input type="hidden" name="enable" value="1">
                <button type="submit" class="btn btn-default">Turn DNSSEC on</button>
            </form>
        {/if}
    </section>
    {/if}

<script>{$ui_js nofilter}</script>
</div>
