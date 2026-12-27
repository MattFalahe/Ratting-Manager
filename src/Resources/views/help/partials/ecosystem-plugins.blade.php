{{-- Every plugin Ratting Manager works with and whether this server has it:
     the crucial ones, a divider, then the optional ones. --}}
@php
    $about = [
        'manager-core' => [
            'icon' => 'fa-network-wired',
            'url' => 'https://github.com/MattFalahe/manager-core',
            'text' => 'The hub of the plugin ecosystem. It carries events and data between the plugins, so each one can use what the others know.',
            'here' => 'Other plugins read Ratting Manager\'s figures through it, for a character, a player or a corporation, and from Manager Core ' . \RattingManager\Services\Ecosystem\PluginStatus::HUB_EVENTS_FROM . ' it tells them when a regular ratter goes quiet or a ratter leaves a tracked corporation. Without it Ratting Manager\'s own pages work the same, and nothing is shared.',
        ],
        'hr-manager' => [
            'icon' => 'fa-users',
            'url' => 'https://github.com/MattFalahe/HR-Manager',
            'text' => 'Follows your members and applicants: who is active, who has gone quiet, and what each one gives back to the corporation.',
            'here' => 'From HR Manager 1.0.2, its member pages show what each member got from ratting and what they paid the corporation, for the corporations Ratting Manager tracks, and its Ratter badge and Ratters count go by the same figures. From HR Manager 1.1.0, its My Corp page shows members their own ratting month by month, and Corp Year shows directors the whole corporation\'s. It reaches them through Manager Core.',
        ],
        'corp-wallet-manager' => [
            'icon' => 'fa-wallet',
            'url' => 'https://github.com/MattFalahe/Corp-Wallet-Manager',
            'text' => 'Corporation wallet analytics and predictions.',
            'here' => 'From Corp Wallet Manager 3.0.3, its member page shows what each member got from ratting, bounties and ESS apart, its Profit Attribution checks the corporation\'s cut against what landed in the corporation journal, and its contribution drop alerts say when the member is on the Gone quiet list, for the corporations Ratting Manager tracks. It reaches them through Manager Core.',
        ],
        'seat-broadcast' => [
            'icon' => 'fa-bullhorn',
            'url' => 'https://github.com/MattFalahe/SeAT-Discord-Pings',
            'text' => 'Sends pings and broadcasts from SeAT to Discord, and keeps a list of your Discord roles with their colours.',
            'here' => 'Settings lists those roles to pick from for notifications and webhooks. SeAT Connector does the same, so one of the two is enough.',
        ],
        'seat-connector' => [
            'icon' => 'fa-plug',
            'url' => 'https://github.com/zenobio93/seat-connector',
            'text' => 'Links SeAT to your Discord server and knows its roles.',
            'here' => 'Settings lists those roles to pick from for notifications and webhooks. SeAT Broadcast does the same, so one of the two is enough, and the older Warlof Discord connector works too.',
        ],
    ];
    $groups = [
        'crucial' => ['Crucial', 'Needed for full functionality.'],
        'optional' => ['Optional', 'Each adds to one feature. Ratting Manager works without them.'],
    ];
    $inGroup = array_count_values(array_column($ecosystem['plugins'], 'role'));
@endphp
<div class="help-card">
    <h3><i class="fas fa-puzzle-piece"></i> Plugins &amp; Ecosystem</h3>
    <p>Ratting Manager works on its own. These plugins add to it, and each one says whether this server has it, checked when this page opens.</p>

    @foreach($groups as $role => [$title, $line])
        @if(!$loop->first)
            <hr class="eco-divider">
        @endif
        <h4 class="eco-group">{{ $title }}</h4>
        <p class="eco-group-line">{{ ($inGroup[$role] ?? 0) > 0 ? $line : 'None.' }}</p>
        @foreach($ecosystem['plugins'] as $key => $plugin)
            @continue($plugin['role'] !== $role)
            <div class="eco-plugin">
                <div class="eco-plugin-head">
                    <i class="fas {{ $about[$key]['icon'] }}"></i>
                    <strong>{{ $plugin['name'] }}</strong>
                    <span class="eco-badges">
                        @foreach($plugin['badges'] as $badge)
                            <span class="badge badge-{{ $badge['tone'] }}{{ $badge['pulse'] ? ' eco-pulse' : '' }}">{{ $badge['label'] }}</span>
                        @endforeach
                    </span>
                </div>
                <p>{{ $about[$key]['text'] }}</p>
                <p><strong>In Ratting Manager:</strong> {{ $about[$key]['here'] }}</p>
                <a href="{{ $about[$key]['url'] }}" target="_blank" rel="noopener" class="eco-link"><i class="fab fa-github"></i> {{ $plugin['name'] }} on GitHub</a>
            </div>
        @endforeach
    @endforeach
</div>
