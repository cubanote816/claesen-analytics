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

    public function test_ownership_is_still_set_before_the_permissions(): void
    {
        $chown = strpos($this->script, 'chown -R www-data:www-data "$RELEASE_DIR"');
        $chmod = strpos($this->script, 'chmod -R u=rwX,g=rwX,o=rX "$RELEASE_DIR"');

        $this->assertNotFalse($chown);
        $this->assertNotFalse($chmod);
        $this->assertLessThan($chmod, $chown);
    }
}
