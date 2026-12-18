<?php

/**
 * The plugin's settings, read each time they are needed.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema;

use Teme\Contracts\Settings\SecretReader;
use Teme\Contracts\Settings\SettingsReader;

final readonly class Options
{
    public const string GROUP = 'plugin.telema';

    public function __construct(private SettingsReader $settings, private SecretReader $secrets) {}

    public function address(): string
    {
        return rtrim(trim($this->settings->string(self::GROUP, 'telema_url')), '/');
    }

    public function project(): string
    {
        return trim($this->settings->string(self::GROUP, 'project_id'));
    }

    public function secret(): string
    {
        return trim((string) $this->secrets->secret(self::GROUP, 'secret'));
    }

    public function ready(): bool
    {
        return $this->address() !== '' && $this->project() !== '' && $this->secret() !== '';
    }

    public function linksByTitle(): bool
    {
        return $this->settings->bool(self::GROUP, 'auto_link');
    }

    /** @return list<string> the content types to link; empty means none */
    public function types(): array
    {
        return array_values($this->settings->stringList(self::GROUP, 'types'));
    }

    public function covers(string $type): bool
    {
        return in_array($type, $this->types(), true);
    }
}
