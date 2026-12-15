<?php

declare(strict_types=1);

final class BuiltinSkillsTest extends WP_UnitTestCase
{
    private const EXPECTED = ['atlas-design', 'custom-theme-build', 'divi5-native', 'divi5-site-playbook', 'gutenberg-build', 'php-compatibility-check', 'safe-change', 'site-go-live-audit', 'skill-creator', 'verify-before-done', 'woocommerce-store'];
    private const FORBIDDEN = ['uploads/dn.php', '8lue', 'cred.json', '.github/skills'];

    /** @return list<string> */
    private function folders(): array
    {
        $found = [];
        foreach (glob(ATLAS_DIR . 'skills/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $found[] = basename($dir);
        }
        sort($found);
        return $found;
    }

    public function test_exactly_the_eleven_builtin_skills_exist(): void
    {
        $this->assertSame(self::EXPECTED, $this->folders());
        $names = array_column(\Atlas\Skills\all(), 'name');
        foreach (self::EXPECTED as $name) {
            $this->assertContains($name, $names);
        }
    }

    public function test_every_skill_is_well_formed(): void
    {
        foreach ($this->folders() as $folder) {
            $file = ATLAS_DIR . "skills/$folder/SKILL.md";
            $this->assertFileExists($file, $folder);
            $this->assertLessThan(20 * 1024, filesize($file), "$folder SKILL.md is too big");
            $parsed = \Atlas\Skills\parse((string) file_get_contents($file));
            $this->assertNotWPError($parsed, $folder);
            $this->assertSame($folder, $parsed['name'], 'name must equal folder name');
            $this->assertLessThan(300, strlen($parsed['description']), "$folder description is too long");
        }
    }

    public function test_no_skill_or_library_file_mentions_site_specific_things(): void
    {
        $files = [ATLAS_DIR . 'lib/divi/dn.php'];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ATLAS_DIR . 'skills', FilesystemIterator::SKIP_DOTS));
        foreach ($it as $item) {
            $files[] = $item->getPathname();
        }
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $text = (string) file_get_contents($file);
            foreach (self::FORBIDDEN as $needle) {
                $this->assertStringNotContainsString($needle, $text, "$file mentions $needle");
            }
        }
    }

    public function test_divi_skill_uses_the_bundled_library(): void
    {
        $body = \Atlas\Skills\get('divi5-native')['body'];
        $this->assertStringContainsString('require_once ATLAS_DN;', $body);
        $this->assertStringContainsString('atlas/check-design', $body);
    }

    public function test_safe_change_and_verify_skills_carry_the_review_rules(): void
    {
        $safe = \Atlas\Skills\get('safe-change')['body'];
        $this->assertStringContainsString('plugins_loaded', $safe);
        $this->assertStringContainsString('post_content', $safe);
        $verify = \Atlas\Skills\get('verify-before-done')['body'];
        foreach (['1440', '820', '390', 'scrollWidth', '.crashed'] as $needle) {
            $this->assertStringContainsString($needle, $verify);
        }
        $gutenberg = \Atlas\Skills\get('gutenberg-build')['body'];
        $this->assertStringContainsString('dynamic blocks', $gutenberg);
    }

    public function test_new_skills_load_and_teach_only_existing_abilities(): void
    {
        $needles = [
            'custom-theme-build' => ['atlas/restore-backup', 'theme.json', 'child theme'],
            'php-compatibility-check' => ['site.php_version', 'atlas/execute-php', 'TOKEN_PARSE'],
            'skill-creator' => ['atlas/skill-write', 'atlas/skill-get', 'No secrets'],
            'atlas-design' => ['atlas/get-design', 'atlas/check-design', 'gcid-'],
        ];
        foreach ($needles as $name => $expected) {
            $skill = \Atlas\Skills\get($name);
            $this->assertNotWPError($skill, $name);
            $this->assertSame('builtin', $skill['source']);
            $this->assertNotSame('', trim($skill['body']), $name);
            foreach ($expected as $needle) {
                $this->assertStringContainsStringIgnoringCase($needle, $skill['body'], "$name lacks $needle");
            }
            preg_match_all('#\batlas/[a-z0-9-]+#', $skill['body'], $m);
            foreach (array_unique($m[0]) as $ability) {
                $this->assertNotNull(wp_get_ability($ability), "$name mentions unknown ability $ability");
            }
        }
    }
}
