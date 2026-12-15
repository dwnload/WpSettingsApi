<?php

declare(strict_types=1);

namespace Dwnload\WpSettingsApi\Api;

use Dwnload\WpSettingsApi\WpSettingsApi;
use TheFrosty\WpUtilities\Models\BaseModel;
use function is_multisite;
use function plugin_basename;
use function sprintf;

/**
 * Class PluginInfo
 * @package Dwnload\WpSettingsApi\Api
 */
class PluginSettings extends BaseModel
{

    /**
     * Field key: register the page in Network Admin and store its sections as network (site) options.
     */
    public const string NETWORK = 'network';

    /** @var string $nonce_s */
    protected string $nonce_s = WpSettingsApi::FILTER_PREFIX . '%s';

    /** @var string $domain */
    private string $domain;

    /** @var string $file */
    private string $file;

    /** @var string $menu_slug */
    private string $menu_slug;

    /** @var bool $network */
    private bool $network = false;

    /** @var string $menu_title */
    private string $menu_title;

    /** @var string $page_title */
    private string $page_title;

    /** @var string $prefix */
    private string $prefix;

    /** @var string $version */
    private string $version;

    public function getDomain(): string
    {
        return $this->domain;
    }

    public function getFile(): string
    {
        return $this->file;
    }

    public function getNonce(): string
    {
        return sprintf($this->nonce_s, plugin_basename($this->getFile()));
    }

    public function isNetwork(): bool
    {
        // On a single site, network options are regular options: treat the page as a site page.
        return $this->network && is_multisite();
    }

    public function getMenuSlug(): string
    {
        return $this->menu_slug ?? $this->domain;
    }

    public function getMenuTitle(): string
    {
        return $this->menu_title;
    }

    public function getPageTitle(): string
    {
        return $this->page_title;
    }

    public function getPrefix(): string
    {
        return $this->prefix;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    protected function setDomain(string $domain): void
    {
        $this->domain = $domain;
    }

    protected function setFile(string $file): void
    {
        $this->file = $file;
    }

    protected function setNetwork(bool $network): void
    {
        $this->network = $network;
    }

    protected function setMenuSlug(string $slug): void
    {
        $this->menu_slug = $slug;
    }

    protected function setMenuTitle(string $title): void
    {
        $this->menu_title = $title;
    }

    protected function setPageTitle(string $title): void
    {
        $this->page_title = $title;
    }

    protected function setPrefix(string $prefix): void
    {
        $this->prefix = $prefix;
    }

    protected function setVersion(string $version): void
    {
        $this->version = $version;
    }
}
