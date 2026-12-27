{{-- Features that need another plugin get boxes of their own, so a missing
     plugin shows on the feature it takes away. Red: a crucial plugin is
     missing, or the connection to it is not built yet. Yellow: only an
     optional one is missing. --}}
@php
    $hub = $ecosystem['hub'];
    $hr = $ecosystem['features']['hr-ratting'];
    $cwm = $ecosystem['features']['cwm-ratting'];
    $roleNames = $ecosystem['features']['role-names'];
@endphp
<h4 class="eco-heading"><i class="fas fa-project-diagram"></i> With other plugins</h4>
<p>These need another plugin. <a href="#plugins" data-goto="plugins">Plugins &amp; Ecosystem</a> says what each one adds and whether this server has it.</p>
<div class="feature-grid">
    <div class="feature-item eco-box eco-hub eco-{{ $hub['state'] }}{{ $hub['state'] !== 'on' ? ' eco-pulse' : '' }}">
        @if($hub['banner'])
            <span class="eco-banner">{{ $hub['banner'] }}</span>
        @endif
        <i class="fas fa-network-wired"></i>
        <h5>Manager Core: The Ecosystem Era</h5>
        <p>Manager Core links the plugins: what happens in one reaches the others, one can ask another for what it knows, and they share prices instead of each fetching its own.</p>
        <p>Through it, other plugins can ask Ratting Manager what a character, a player or a corporation ratted, and from Manager Core {{ \RattingManager\Services\Ecosystem\PluginStatus::HUB_EVENTS_FROM }} they hear when a regular ratter goes quiet or a ratter leaves a tracked corporation.</p>
        @if(!$hub['installed'])
            <p class="eco-note">Manager Core is not installed on this server. Ratting Manager's own pages work the same without it.</p>
        @elseif(!$hub['events'])
            <p class="eco-note">This server's Manager Core is older than {{ \RattingManager\Services\Ecosystem\PluginStatus::HUB_EVENTS_FROM }}. Other plugins can ask for the figures, but hear of no ratter going quiet or leaving until it is updated.</p>
        @endif
    </div>
    <div class="feature-item eco-box eco-{{ $hr['state'] }}{{ $hr['state'] !== 'on' ? ' eco-pulse' : '' }}">
        @if($hr['banner'])
            <span class="eco-banner">{{ $hr['banner'] }}</span>
        @endif
        <i class="fas fa-users"></i>
        <h5>Ratting in HR Manager</h5>
        <p>For the corporations Ratting Manager tracks, HR Manager's member pages show what each member got from ratting and what they paid the corporation, and its Ratter badge and Ratters count go by the same figures. From HR Manager 1.1.0, its My Corp page shows members their own ratting month by month, and Corp Year the whole corporation's. <span class="rm-new-badge">New</span></p>
        @if($hr['state'] === 'on')
            <span class="badge badge-success eco-tag">With Manager Core and HR Manager</span>
        @else
            <p class="eco-note">Needs {{ $hr['needs'] }}. Until then HR Manager works out ratting its own way.</p>
        @endif
    </div>
    <div class="feature-item eco-box eco-{{ $cwm['state'] }}{{ $cwm['state'] !== 'on' ? ' eco-pulse' : '' }}">
        @if($cwm['banner'])
            <span class="eco-banner">{{ $cwm['banner'] }}</span>
        @endif
        <i class="fas fa-wallet"></i>
        <h5>Ratting in Corp Wallet Manager</h5>
        <p>For the corporations Ratting Manager tracks, Corp Wallet Manager's member page shows what each member got from ratting, bounties and ESS apart, its Profit Attribution checks the corporation's cut against what landed in the corporation journal, and its contribution drop alerts say when the member has gone quiet here.</p>
        @if($cwm['state'] === 'on')
            <span class="badge badge-success eco-tag">With Manager Core and Corp Wallet Manager</span>
        @else
            <p class="eco-note">Needs {{ $cwm['needs'] }}. Until then Corp Wallet Manager works without them.</p>
        @endif
    </div>
    <div class="feature-item eco-box eco-{{ $roleNames['state'] }}{{ $roleNames['state'] !== 'on' ? ' eco-pulse' : '' }}">
        @if($roleNames['banner'])
            <span class="eco-banner">{{ $roleNames['banner'] }}</span>
        @endif
        <i class="fas fa-user-tag"></i>
        <h5>Roles picked by name</h5>
        <p>Settings lists your Discord roles to pick from for each notification and webhook, instead of a role ID typed by hand.</p>
        @if($roleNames['state'] === 'on')
            <span class="badge badge-success eco-tag">With {{ $roleNames['using'] }}</span>
        @else
            <p class="eco-note">Needs {{ $roleNames['needs'] }}. Until then, type a role as its ID.</p>
        @endif
    </div>
</div>
