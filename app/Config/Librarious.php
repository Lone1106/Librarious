<?php

declare(strict_types=1);

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Settings of Librarious that CodeIgniter has no config class for. Set them in .env (see the `env` template):
 *
 *   librarious.testMode       = true
 *   librarious.setupPassword  = 'at least 10 characters'
 *   librarious.hsts           = true
 *   librarious.dataDir        = '/home/me/librarious-data'
 *   librarious.trustedProxies = '173.245.48.0/20, 2400:cb00::/32'
 *   librarious.clientIpHeader = 'CF-Connecting-IP'
 *
 * Everything else is configured with CodeIgniter's own keys (app.baseURL, email.SMTPHost …). Library settings (name,
 * logo, colour, language, lending rules …) are stored in the database and edited under Settings.
 */
class Librarious extends BaseConfig
{
    /**
     * Test version to share: no e-mails are sent – login codes, invitation links etc. are shown on screen instead, and
     * every page says it is a test version. Only use it with test data: anyone can sign in as any member.
     */
    public bool $testMode = false;

    /** Required for the initial setup (at least 10 characters). Can be removed after the setup. */
    public string $setupPassword = '';

    /** Send an HSTS header on HTTPS responses – only if the whole domain is reachable via HTTPS. */
    public bool $hsts = false;

    /** Folder for the database (and temporary backup copies). Empty = writable/data. */
    public string $dataDir = '';

    /**
     * Behind a proxy or CDN: its addresses or ranges (comma-separated) and the header in which it passes on the
     * visitor's IP address – sign-in attempts are limited per IP address. Fed into Config\App::$proxyIPs, so
     * CodeIgniter's getIPAddress() trusts the header only for requests from these addresses.
     */
    public string $trustedProxies = '';

    public string $clientIpHeader = 'X-Forwarded-For';

    /** Folder of the database, without trailing slash. */
    public function dataDir(): string
    {
        return rtrim($this->dataDir !== '' ? $this->dataDir : WRITEPATH . 'data', '/\\');
    }

    /** Path of the SQLite database. */
    public function databasePath(): string
    {
        return $this->dataDir() . DIRECTORY_SEPARATOR . 'librarious.sqlite';
    }

    /**
     * The proxies as Config\App::$proxyIPs expects them: address or range => header.
     *
     * @return array<string, string>
     */
    public function proxyIPs(): array
    {
        $proxies = array_filter(array_map('trim', explode(',', $this->trustedProxies)));

        return array_fill_keys($proxies, $this->clientIpHeader);
    }
}
