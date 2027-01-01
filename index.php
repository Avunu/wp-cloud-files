<?php

/**
 * Plugin Name: WP Cloud Files
 * Plugin URI: https://avunu.net/
 * Description: Use S3 for WordPress uploads. This plugin moves uploaded files to S3 and redirects request to them from there.
 * x-release-please-start-version
 * Version: 0.6.2
 * x-release-please-end
 * Author: Avunu
 * Author URI: https://avunu.net/
 * License: GPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Requires PHP: 8.3
 * Requires at least: 6.6
 * Tested up to: 7.0
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

// Dependencies. The release zip bundles its own vendor/. Under Composer (a
// Bedrock site, for example) the plugin directory has no vendor/ and the
// project's autoloader, loaded before WordPress, already provides everything.
$wpcfOwnVendor = __DIR__ . '/vendor/autoload.php';
if (file_exists($wpcfOwnVendor)) {
    require_once $wpcfOwnVendor;
}

if (!class_exists(\Aws\S3\S3Client::class)) {
    add_action('admin_notices', function () {
        echo '<div class="error"><p>';
        echo 'WP Cloud Files plugin requires its Composer dependencies. Install the release zip, which bundles them,'
            . ' or require avunu/wp-cloud-files with Composer.';
        echo '</p></div>';
    });
    return; // Stop plugin initialization if dependencies are missing
}

// Self-update from GitHub releases, for installs of the release zip only. A
// Composer-managed install is updated by Composer, and a site where file
// modifications are off (DISALLOW_FILE_MODS) cannot install updates at all,
// so neither loads the update checker. Registered before the S3 gate so updates work even when the
// plugin isn't configured yet.
if (file_exists($wpcfOwnVendor) && wp_is_file_mod_allowed('wp_cloud_files_update_checker')) {
    require_once __DIR__ . '/vendor/yahnis-elsts/plugin-update-checker/plugin-update-checker.php';

    $wpcfUpdateChecker = \YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker(
        'https://github.com/Avunu/wp-cloud-files/',
        __FILE__,
        'wp-cloud-files'
    );
    // Download the built release asset, not GitHub's source tarball (which
    // lacks vendor/). The name is anchored so only exactly wp-cloud-files.zip
    // matches, and REQUIRE_RELEASE_ASSETS stops the checker from falling back
    // to GitHub's auto-generated source zipball when no asset matches: a
    // release without the built zip is skipped, never installed from source.
    // getVcsApi() is typed as the base Api, and enableReleaseAssets() only
    // exists on the GitHub/GitLab implementations. Checking for the method
    // rather than a versioned class name (v6p0\Vcs\GitHubApi) keeps this
    // working across update-checker releases.
    $wpcfVcsApi = $wpcfUpdateChecker->getVcsApi();
    if (method_exists($wpcfVcsApi, 'enableReleaseAssets')) {
        $wpcfVcsApi->enableReleaseAssets(
            '/^wp-cloud-files\.zip$/',
            $wpcfVcsApi::REQUIRE_RELEASE_ASSETS
        );
    }
}
unset($wpcfOwnVendor);

// Load autoloader
spl_autoload_register(function ($class) {
    $prefix = 'Avunu\\WPCloudFiles\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (file_exists($file)) {
            require $file;
        }
    }
});

// A plugin loaded after this one may bundle another version of the AWS SDK.
add_action('plugins_loaded', ['Avunu\\WPCloudFiles\\SdkLoader', 'prefer'], PHP_INT_MIN);

// Register CLI commands if WP-CLI is available
if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('wp-cloud-files', 'Avunu\\WPCloudFiles\\CLI');
    WP_CLI::add_command('wp-cloud-files regenerate-thumbnails', ['Avunu\\WPCloudFiles\\CLI', 'regenerate_thumbnails']);
}

// Bootstrap the plugin
add_action('plugins_loaded', function () {
    $mode = Avunu\WPCloudFiles\Plugin::configuredMode();
    if ($mode !== null) {
        Avunu\WPCloudFiles\Plugin::boot($mode);
    } else {
        add_action('admin_notices', function () {
            echo '<div class="error"><p>';
            echo 'WP Cloud Files plugin requires S3_KEY, S3_SECRET, S3_BUCKET, S3_ENDPOINT, and S3_PUBLIC_URL,'
                . ' as constants or environment variables.';
            echo '</p></div>';
        });
    }
});

// Register activation hook to check requirements
// Must stay in step with the "Requires PHP" header and composer.json: a lower
// bound here let PHP 8.1/8.2 sites activate cleanly and then fatal at runtime on
// dependencies that need 8.3.
register_activation_hook(__FILE__, function () {
    if (version_compare(PHP_VERSION, '8.3', '<')) {
        deactivate_plugins(plugin_basename(__FILE__));
        wp_die('WP Cloud Files requires PHP 8.3 or higher.');
    }
});
