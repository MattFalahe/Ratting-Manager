<?php

namespace RattingManager\Http\Controllers;

use RattingManager\Services\Configuration\SettingsRegistry;
use RattingManager\Services\Ecosystem\PluginStatus;
use RattingManager\Services\HelpPages;
use RattingManager\Services\VersionChecker;
use RattingManager\Support\Access;
use Seat\Web\Http\Controllers\Controller;

class HelpController extends Controller
{
    public function index(VersionChecker $versions)
    {
        $help = new HelpPages(auth()->user());

        return view('ratting-manager::help.index', [
            'help' => $help,
            'closedOut' => Access::closedOut(),
            'sessionGap' => SettingsRegistry::default('data.session_gap_minutes'),
            // Asks Packagist, so only for a reader who gets the card.
            'versionStatus' => $help->shows('overview.version') ? $versions->getStatus() : null,
            'ecosystem' => PluginStatus::forHelp(),
        ]);
    }
}
