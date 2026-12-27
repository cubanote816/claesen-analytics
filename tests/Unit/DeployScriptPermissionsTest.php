<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * CLA-880 — infrastructure/scripts/deploy.sh ran `chmod -R 775` over the whole
 * release and shared storage, which made every file executable (production
 * catalog images were -rwxrwxr-x). The permissions step must keep directories
 * traversable without adding the execute bit to plain files: `rwX` only sets x
 * on directories and on files that already have it (artisan, real scripts).
 *
 * Note: deploy.yml runs the server copy /opt/claesen/scripts/deploy.sh; a
 * change here only takes effect once it is installed there.
 */
class DeployScriptPermissionsTest extends TestCase
{
    private string $script;

    protected function setUp(): void
    {
        $this->script = (string) file_get_contents(dirname(__DIR__, 2).'/infrastructure/scripts/deploy.sh');
    }

    public function test_the_release_permissions_do_not_make_every_file_executable(): void
    {
        $this->assertDoesNotMatchRegularExpression('/chmod\s+-R\s+0?7[57][57]\s+"?\$\{?RELEASE_DIR\b/', $this->script);
        $this->assertStringContainsString('chmod -R u=rwX,g=rwX,o=rX "$RELEASE_DIR"', $this->script);
    }

    public function test_the_shared_storage_permissions_do_not_make_every_file_executable(): void
    {
        $this->assertDoesNotMatchRegularExpression('/chmod\s+-R\s+0?7[57][57]\s+"?\$\{?SHARED_DIR\}?\/storage\b/', $this->script);
        $this->assertStringContainsString('chmod -R u=rwX,g=rwX,o=rX "$SHARED_DIR/storage"', $this->script);
    }

    /**
     * The production copy of the script restricts the cached config files right
     * after `config:cache`: they hold sensitive values in clear text, so others
     * must not read them (www-data reads them as owner, deploy users via the
     * www-data group). The repo copy must keep that step so installing it on the
     * server does not drop it, and the release-wide chmod must run before it.
     */
    public function test_cached_config_files_are_not_readable_by_others_after_config_cache(): void
    {
        $configCache = strpos($this->script, '/artisan" config:cache');
        $restrict = strpos($this->script, 'chmod 640 "$RELEASE_DIR"/bootstrap/cache/*.php');
        $releaseChmod = strpos($this->script, 'chmod -R u=rwX,g=rwX,o=rX "$RELEASE_DIR"');

        $this->assertNotFalse($configCache);
        $this->assertNotFalse($restrict, 'deploy.sh must chmod 640 the cached config files after config:cache.');
        $this->assertNotFalse($releaseChmod);
        $this->assertLessThan($restrict, $configCache);
        $this->assertLessThan($restrict, $releaseChmod);
    }

    public function test_ownership_is_still_set_before_the_permissions(): void
    {
        $chown = strpos($this->script, 'chown -R www-data:www-data "$RELEASE_DIR"');
        $chmod = strpos($this->script, 'chmod -R u=rwX,g=rwX,o=rX "$RELEASE_DIR"');

        $this->assertNotFalse($chown);
        $this->assertNotFalse($chmod);
        $this->assertLessThan($chmod, $chown);
    }
}
