<?php

namespace Workflow;

/**
 * Updater
 *
 * Checks the latest GitHub release of this fork at most once a day in a
 * background process, and offers the update as an extra result so it can
 * be installed from Alfred.
 */
class Updater
{
    const REPOSITORY = 'rehannali/alfred-calculate-anything';
    const ASSET = 'Calculate.Anything.alfredworkflow';
    const CHECK_EVERY = 86400;

    /**
     * Release download URLs that may be opened
     *
     * @return string
     */
    public static function downloadPrefix()
    {
        return 'https://github.com/' . self::REPOSITORY . '/releases/download/';
    }


    /**
     * Whether update checks are enabled in the configuration
     *
     * @return bool
     */
    public static function enabled()
    {
        $value = getenv('check_updates');
        return !in_array($value, ['0', 'false', 'no'], true);
    }


    /**
     * Installed version
     *
     * @return string
     */
    public static function currentVersion()
    {
        $version = getenv('alfred_workflow_version');
        if (!empty($version)) {
            return $version;
        }

        $plist = \Alfred\workflowDir('/info.plist');
        if (is_readable($plist) && preg_match('/<key>version<\/key>\s*<string>([^<]+)<\/string>\s*<key>webaddress/', file_get_contents($plist), $m)) {
            return $m[1];
        }

        return '0.0.0';
    }


    private static function cacheFile()
    {
        return \Alfred\getDataPath('update.json');
    }


    private static function readCache()
    {
        $file = self::cacheFile();
        if (!is_readable($file)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }


    private static function writeCache(array $data)
    {
        $file = self::cacheFile();
        \Alfred\createDir(dirname($file));
        file_put_contents($file, json_encode($data));
    }


    /**
     * Available update, starts a background check when the
     * last one is older than a day
     *
     * @return array|null ['version' => '4.3.0', 'url' => '...']
     */
    public static function available()
    {
        if (!self::enabled()) {
            return null;
        }

        $cache = self::readCache();
        $checked = isset($cache['checked_at']) ? (int) $cache['checked_at'] : 0;

        if (time() - $checked > self::CHECK_EVERY) {
            // mark the check first so typing does not start several of them
            $cache['checked_at'] = time();
            self::writeCache($cache);
            $script = \Alfred\workflowDir('/workflow/lib/check-update.php');
            shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' > /dev/null 2>&1 &');
        }

        if (
            !empty($cache['latest']) && !empty($cache['url'])
            && str_starts_with($cache['url'], self::downloadPrefix())
            && version_compare($cache['latest'], self::currentVersion(), '>')
        ) {
            return ['version' => $cache['latest'], 'url' => $cache['url']];
        }

        return null;
    }


    /**
     * Fetch the latest release from GitHub and store it
     * runs in the background from workflow/lib/check-update.php
     *
     * @return void
     */
    public static function refresh()
    {
        $cache = self::readCache();
        $cache['checked_at'] = time();

        $curl = curl_init('https://api.github.com/repos/' . self::REPOSITORY . '/releases/latest');
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FAILONERROR => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => [
                'Accept: application/vnd.github+json',
                'User-Agent: Calculate-Anything-Alfred-Workflow',
            ],
        ]);
        $response = curl_exec($curl);
        $release = is_string($response) ? json_decode($response, true) : null;

        if (is_array($release) && !empty($release['tag_name']) && empty($release['draft']) && empty($release['prerelease'])) {
            foreach (isset($release['assets']) ? $release['assets'] : [] as $asset) {
                if (isset($asset['name'], $asset['browser_download_url']) && $asset['name'] === self::ASSET) {
                    $cache['latest'] = ltrim($release['tag_name'], 'v');
                    $cache['url'] = $asset['browser_download_url'];
                }
            }
        }

        self::writeCache($cache);
    }


    /**
     * Download the release and open it so Alfred installs it
     *
     * @param string $url
     * @return string message for the notification
     */
    public static function install($url)
    {
        if (!str_starts_with((string) $url, self::downloadPrefix())) {
            return 'The update link is not a release of ' . self::REPOSITORY;
        }

        $dir = sys_get_temp_dir() . '/calculate-anything-update-' . getmypid();
        @mkdir($dir, 0700, true);
        $file = $dir . '/' . self::ASSET;

        $handle = fopen($file, 'w');
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_FILE => $handle,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_FAILONERROR => true,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_HTTPHEADER => ['User-Agent: Calculate-Anything-Alfred-Workflow'],
        ]);
        $ok = curl_exec($curl);
        fclose($handle);

        if (!$ok || filesize($file) === 0) {
            return 'The update could not be downloaded, try again later';
        }

        // Alfred shows its update dialog and keeps the configuration
        shell_exec('open ' . escapeshellarg($file));
        return 'Opening the update in Alfred';
    }
}
