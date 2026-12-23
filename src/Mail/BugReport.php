<?php

namespace Creopse\Creopse\Mail;

use Composer\InstalledVersions;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * What is wrong with the panel, with the versions needed to look into it
 */
class BugReport extends Mailable
{
    /**
     * What the editor of the panel writes
     */
    private const TAGS = '<p><br><strong><b><i><em><u><s><code><pre><ul><ol><li><blockquote><h2><h3><h4><a><img><figure><table><tbody><thead><tr><td><th><hr>';

    public function __construct(private string $report, private ?string $panel = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Bug report - Creopse', tags: ['bug-report']);
    }

    public function content(): Content
    {
        $versions = array_filter([
            'Panel' => $this->panel,
            'Package' => InstalledVersions::isInstalled('creopse/creopse')
                ? InstalledVersions::getPrettyVersion('creopse/creopse')
                : null,
            'Laravel' => app()->version(),
            'PHP' => PHP_VERSION,
        ]);

        $lines = array_map(
            fn (string $name, string $version) => e("{$name}: {$version}"),
            array_keys($versions),
            $versions
        );

        return new Content(htmlString: strip_tags($this->report, self::TAGS).'<hr><p>'.implode('<br>', $lines).'</p>');
    }
}
