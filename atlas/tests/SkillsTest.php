<?php

declare(strict_types=1);

final class SkillsTest extends WP_UnitTestCase
{
    private const MD = "---\nname: site-note\ndescription: A skill written on the site.\n---\n\nSite body.\n";

    public function set_up(): void
    {
        parent::set_up();
        add_filter('atlas_skill_dirs', static fn(array $dirs): array => [__DIR__ . '/fixtures/skills/']);
        \Atlas\Settings\enable();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
    }

    private function by_name(string $name): ?array
    {
        foreach (\Atlas\Skills\all() as $skill) {
            if ($skill['name'] === $name) {
                return $skill;
            }
        }
        return null;
    }

    public function test_parse_valid_front_matter(): void
    {
        $r = \Atlas\Skills\parse(self::MD);
        $this->assertSame('site-note', $r['name']);
        $this->assertSame('A skill written on the site.', $r['description']);
        $this->assertSame('Site body.', trim($r['body']));
    }

    /**
     * @dataProvider invalid_markdown
     */
    public function test_parse_rejects_invalid(string $md): void
    {
        $r = \Atlas\Skills\parse($md);
        $this->assertWPError($r);
        $this->assertSame('atlas_skill_invalid', $r->get_error_code());
    }

    public static function invalid_markdown(): array
    {
        return [
            'no front matter' => ["# Just a heading\n"],
            'no name' => ["---\ndescription: x\n---\nbody"],
            'no description' => ["---\nname: ok-name\n---\nbody"],
            'bad name' => ["---\nname: Bad Name!\ndescription: x\n---\nbody"],
            'name too short' => ["---\nname: a\ndescription: x\n---\nbody"],
        ];
    }

    public function test_all_lists_fixture_skill_with_files(): void
    {
        $skill = $this->by_name('demo-skill');
        $this->assertSame('builtin', $skill['source']);
        $this->assertTrue($skill['enabled']);
        $this->assertSame(['references/ref.md'], $skill['files']);
    }

    public function test_get_returns_body_and_files(): void
    {
        $r = \Atlas\Skills\get('demo-skill');
        $this->assertStringContainsString('Body text of the demo skill.', $r['body']);
        $this->assertSame(['references/ref.md'], $r['files']);
    }

    public function test_get_returns_a_reference_file(): void
    {
        $r = \Atlas\Skills\get('demo-skill', 'references/ref.md');
        $this->assertSame('demo-skill', $r['name']);
        $this->assertSame('references/ref.md', $r['file']);
        $this->assertStringContainsString('Reference file', $r['content']);
    }

    /**
     * @dataProvider escaping_paths
     */
    public function test_file_outside_the_skill_folder_is_refused(string $file): void
    {
        $r = \Atlas\Skills\get('demo-skill', $file);
        $this->assertWPError($r);
        $this->assertSame('atlas_path_invalid', $r->get_error_code());
    }

    public static function escaping_paths(): array
    {
        return [
            'parent folders' => ['../../atlas.php'],
            'absolute' => ['/etc/passwd'],
            'sibling skill' => ['../other-skill/SKILL.md'],
            'missing file' => ['references/none.md'],
            'backslashes' => ['..\\other-skill\\SKILL.md'],
        ];
    }

    public function test_unknown_skill_is_not_found(): void
    {
        $r = \Atlas\Skills\get('nope-nope');
        $this->assertWPError($r);
        $this->assertSame('atlas_skill_not_found', $r->get_error_code());
        $this->assertSame(404, $r->get_error_data()['status']);
    }

    public function test_save_creates_a_site_skill(): void
    {
        $r = \Atlas\Skills\save(self::MD);
        $this->assertSame(['name' => 'site-note', 'source' => 'site', 'created' => true], $r);
        $this->assertSame('site', $this->by_name('site-note')['source']);
        $this->assertFalse(\Atlas\Skills\save(self::MD)['created']);
    }

    public function test_save_rejects_invalid_markdown(): void
    {
        $this->assertWPError(\Atlas\Skills\save("no front matter"));
    }

    public function test_site_skill_overrides_builtin_of_same_name(): void
    {
        \Atlas\Skills\save("---\nname: demo-skill\ndescription: Site version.\n---\nSite body.\n");
        $skill = $this->by_name('demo-skill');
        $this->assertSame('site', $skill['source']);
        $this->assertSame('Site version.', $skill['description']);
        $this->assertCount(1, array_filter(\Atlas\Skills\all(), static fn(array $s): bool => $s['name'] === 'demo-skill'));
    }

    public function test_disabled_site_skill_hides_the_builtin_too(): void
    {
        \Atlas\Skills\save("---\nname: demo-skill\ndescription: Off.\n---\nx\n", false);
        $skill = $this->by_name('demo-skill');
        $this->assertFalse($skill['enabled']);
        $this->assertSame('site', $skill['source']);
        $this->assertWPError(\Atlas\Skills\get('demo-skill'));
    }

    public function test_delete_of_builtin_is_refused(): void
    {
        $r = \Atlas\Skills\delete('demo-skill');
        $this->assertWPError($r);
        $this->assertSame('atlas_skill_builtin', $r->get_error_code());
    }

    public function test_delete_removes_a_site_skill_and_restores_the_builtin(): void
    {
        \Atlas\Skills\save("---\nname: demo-skill\ndescription: Site version.\n---\nx\n");
        $this->assertTrue(\Atlas\Skills\delete('demo-skill'));
        $this->assertSame('builtin', $this->by_name('demo-skill')['source']);
    }

    public function test_delete_of_unknown_skill_is_not_found(): void
    {
        $this->assertSame('atlas_skill_not_found', \Atlas\Skills\delete('nope-nope')->get_error_code());
    }

    public function test_markdown_returns_the_source_of_builtin_and_site_skills(): void
    {
        $builtin = \Atlas\Skills\markdown('demo-skill');
        $this->assertStringStartsWith("---\nname: demo-skill", $builtin);
        \Atlas\Skills\save(self::MD, false);
        $this->assertSame(self::MD, \Atlas\Skills\markdown('site-note'));
        $this->assertSame('atlas_skill_not_found', \Atlas\Skills\markdown('nope-nope')->get_error_code());
    }

    public function test_abilities_are_registered_public_with_hints(): void
    {
        foreach (['skill-list', 'skill-get', 'skill-write', 'skill-delete'] as $short) {
            $ability = wp_get_ability('atlas/' . $short);
            $this->assertNotNull($ability, $short);
            $meta = $ability->get_meta();
            $this->assertTrue($meta['mcp']['public'], $short);
            $this->assertNotSame('', $meta['annotations']['instructions'], $short);
        }
        $this->assertTrue(wp_get_ability('atlas/skill-list')->get_meta()['annotations']['readonly']);
        $this->assertTrue(wp_get_ability('atlas/skill-get')->get_meta()['annotations']['readonly']);
        $this->assertTrue(wp_get_ability('atlas/skill-delete')->get_meta()['annotations']['destructive']);
    }

    public function test_abilities_round_trip(): void
    {
        $this->assertSame('site-note', wp_get_ability('atlas/skill-write')->execute(['markdown' => self::MD])['name']);
        $names = array_column(wp_get_ability('atlas/skill-list')->execute([])['skills'], 'name');
        $this->assertContains('site-note', $names);
        $this->assertSame('demo-skill', wp_get_ability('atlas/skill-get')->execute(['name' => 'demo-skill'])['name']);
        $this->assertTrue(wp_get_ability('atlas/skill-delete')->execute(['name' => 'site-note'])['deleted']);
    }
}
