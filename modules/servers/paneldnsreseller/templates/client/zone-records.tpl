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
        {if $ns_check && $ns_check.state == 'here'}
            <p><strong>Your domain points here.</strong> Changes to these records are live. <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=nameservers&amp;zone={$zone.id|escape}#dns-manager">See its nameservers</a></p>
        {else}
            <p>These records work once your domain has these nameservers:</p>
            <ul class="dnsm-ns dnsm-mono">
                {foreach $nameservers as $ns}<li>{$ns|escape}</li>{/foreach}
            </ul>
            {* The order that avoids an outage: copy first, then change the nameservers. *}
            <ol class="dnsm-steps">
                <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=scan&amp;zone={$zone.id|escape}#dns-manager">Copy the records your domain has now</a>, if it is in use already.</li>
                <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=nameservers&amp;zone={$zone.id|escape}#dns-manager">Change or check the nameservers</a>.</li>
            </ol>
        {/if}
    {/if}
    {if $zone_live}<p><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=email&amp;zone={$zone.id|escape}#dns-manager">Set up email for Google Workspace or Microsoft 365</a></p>{/if}

    <section class="dnsm-section" aria-labelledby="dnsm-form-title">
        <h3 id="dnsm-form-title">{if $form.record_id}Edit this record{else}Add a record{/if}</h3>
        <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction={if $form.record_id}do-record-update{else}do-record-create{/if}#dns-manager">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="enc" value="&amp;&quot;">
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
                                <option value="{$type|escape}" data-help="{$help|escape}" data-example="{$examples.$type|escape}" data-label="{$labels.$type|escape}" data-name="{$names.$type|escape}"{if $type == $form.type} selected{/if}>{$type|escape}</option>
                            {/foreach}
                        </select>
                        <noscript><button type="submit" class="btn btn-default btn-sm" name="show_fields" value="1" formnovalidate>Show the fields for this type</button></noscript>
                    {/if}
                </div>
                <div>
                    <label for="dnsm-name">Name</label>
                    <input type="text" class="form-control" id="dnsm-name" name="name" value="{$form.name|escape}" maxlength="253"
                           autocapitalize="none" autocomplete="off" spellcheck="false" aria-describedby="dnsm-name-help">
                    <p class="dnsm-help" id="dnsm-name-help">For example <span class="dnsm-mono" id="dnsm-name-example">{if $form.type_fixed}www{else}{$names[$form.type]|escape}{/if}</span>. Leave empty, or use @, for {$zone.name|escape} itself.</p>
                </div>
                <div id="dnsm-value-field"{if $form.is_guided} hidden{/if}>
                    <label for="dnsm-value" id="dnsm-value-label">{if $form.type_fixed}Value{else}{$labels[$form.type]|escape}{/if}</label>
                    <input type="text" class="form-control" id="dnsm-value" name="content" value="{$form.content|escape}" required{if $form.is_guided} disabled{/if} maxlength="4096"
                           autocapitalize="none" autocomplete="off" spellcheck="false" aria-describedby="dnsm-value-help">
                    <p class="dnsm-help" id="dnsm-value-help">{if $form.type_fixed}Change it only if you know this type of record.{else}Example: <span class="dnsm-mono" id="dnsm-example">{$examples[$form.type]|escape}</span>{/if}</p>
                </div>
                {if !$form.type_fixed}
                    <p class="dnsm-help dnsm-wide" id="dnsm-type-help">{$types[$form.type]|escape}</p>
                    {* RECORD-FORM-01: SRV, CAA, TLSA and SSHFP have a field per part. *}
                    {foreach $guided as $g}
                        <fieldset class="dnsm-wide" data-dnsm-parts="{$g.type|escape}"{if !$g.on} hidden disabled{/if}>
                            <legend>{$g.type|escape} settings</legend>
                            <div class="dnsm-parts">
                            {foreach $g.fields as $f}
                                <div>
                                    <label for="dnsm-{$f.name|escape}">{$f.label|escape}</label>
                                    {if $f.options}
                                        <select class="form-control custom-select" id="dnsm-{$f.name|escape}" name="{$f.name|escape}">
                                            {foreach $f.options as $o}<option value="{$o.value|escape}"{if $o.selected} selected{/if}>{$o.label|escape}</option>{/foreach}
                                        </select>
                                    {else}
                                        <input type="text" class="form-control" id="dnsm-{$f.name|escape}" name="{$f.name|escape}" value="{$f.value|escape}" maxlength="1024"
                                               autocapitalize="none" autocomplete="off" spellcheck="false"{if $f.help} aria-describedby="dnsm-{$f.name|escape}-help"{/if}>
                                    {/if}
                                    {if $f.help}<p class="dnsm-help" id="dnsm-{$f.name|escape}-help">{$f.help|escape}</p>{/if}
                                </div>
                            {/foreach}
                            </div>
                            <details{if $g.raw} open{/if}>
                                <summary>Enter it as one line instead</summary>
                                <label for="dnsm-raw-{$g.type|escape}">Whole value</label>
                                <input type="text" class="form-control" id="dnsm-raw-{$g.type|escape}" name="raw_content" value="{$g.raw|escape}" maxlength="4096"
                                       autocapitalize="none" autocomplete="off" spellcheck="false" aria-describedby="dnsm-raw-{$g.type|escape}-help">
                                <p class="dnsm-help" id="dnsm-raw-{$g.type|escape}-help">If you fill this in, it is used instead of the fields above. Example: <span class="dnsm-mono">{$g.example|escape}</span></p>
                            </details>
                        </fieldset>
                    {/foreach}
                    <div id="dnsm-priority-field">
                        <label for="dnsm-priority">Priority</label>
                        <input type="number" class="form-control" id="dnsm-priority" name="priority" value="{$form.priority|escape}" min="0" max="65535" inputmode="numeric" aria-describedby="dnsm-priority-help">
                        <p class="dnsm-help" id="dnsm-priority-help">Only for MX and SRV. The lowest number is tried first, for example 10.</p>
                    </div>
                {/if}
                {* RECORD-NOTE-01: only when PanelDNS keeps notes; the customer and the reseller share them. *}
                {if $show_notes}
                    <div class="dnsm-wide">
                        <label for="dnsm-note">Note (optional)</label>
                        <input type="text" class="form-control" id="dnsm-note" name="note" value="{$form.note|escape}" maxlength="500" aria-describedby="dnsm-note-help">
                        <p class="dnsm-help" id="dnsm-note-help">For example what the record is for. It is not part of your DNS. Our support team can read and change it too.</p>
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
            <p>{if $records_limit > 0}{$records_total|escape} of {$records_limit|escape} used.{else}{$records_total|escape} in total.{/if}</p>
            {* SEARCH-01: a plain GET form, so it works without JavaScript. *}
            {if $show_search}
                <form method="get" action="clientarea.php#dns-manager" role="search" class="dnsm-search">
                    <input type="hidden" name="action" value="productdetails">
                    <input type="hidden" name="id" value="{$service_id|escape}">
                    <input type="hidden" name="customAction" value="records">
                    <input type="hidden" name="zone" value="{$zone.id|escape}">
                    <div class="dnsm-search-text">
                        <label for="dnsm-q">Find a record</label>
                        <input type="search" class="form-control" id="dnsm-q" name="dnsq" value="{$dns_search|escape}" maxlength="100" autocapitalize="none" spellcheck="false">
                    </div>
                    <div>
                        <label for="dnsm-kind">Type</label>
                        <select class="form-control custom-select" id="dnsm-kind" name="dnstype">
                            <option value="">All</option>
                            {foreach $kinds as $k}<option value="{$k|escape}"{if $k == $kind} selected{/if}>{$k|escape}</option>{/foreach}
                        </select>
                    </div>
                    <button type="submit" class="btn btn-default">Search</button>
                </form>
                {if $dns_search || $kind}
                    <p role="status">{if $found == 1}1 record found.{else}{$found|escape} records found.{/if} <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dnsm-records-title">Show all</a></p>
                {/if}
            {/if}
            {if $records|@count == 0}
                <p>{if $records_total == 0}No records yet. Add one above.{else}No records to show here.{/if}</p>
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
                            <td role="cell" data-label="Value"><span class="dnsm-mono">{$r.content|escape}</span>{if $r.shows_priority}<div class="dnsm-help">Priority {$r.priority|escape}</div>{/if}{if $r.note}<div class="dnsm-help">Note: {$r.note|escape}</div>{/if}</td>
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
            {if $pager.pages > 1}
                <nav class="dnsm-pager" aria-label="Pages of records">
                    {if $pager.prev}<a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}&amp;dnsq={$dns_search|escape:'url'}&amp;dnstype={$kind|escape:'url'}&amp;dnspage={$pager.prev|escape}#dnsm-records-title">Previous</a>{/if}
                    <span>Page {$pager.page|escape} of {$pager.pages|escape}</span>
                    {if $pager.next}<a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}&amp;dnsq={$dns_search|escape:'url'}&amp;dnstype={$kind|escape:'url'}&amp;dnspage={$pager.next|escape}#dnsm-records-title">Next</a>{/if}
                </nav>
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
