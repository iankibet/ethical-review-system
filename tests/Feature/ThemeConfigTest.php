<?php

namespace Tests\Feature;

use App\Support\BrandColor;
use Dotenv\Dotenv;
use Tests\TestCase;

class ThemeConfigTest extends TestCase
{
    public function test_the_spa_shell_exposes_brand_colours_and_app_name(): void
    {
        config(['app.name' => 'Acme Ops', 'theme.primary' => '#7c3aed', 'theme.secondary' => '#f59e0b']);

        $this->withoutVite()->get('/')
            ->assertOk()
            ->assertSee('--sh-primary: #7c3aed;', false)
            ->assertSee('--sh-secondary: #f59e0b;', false)
            ->assertSee('<meta name="application-name" content="Acme Ops">', false);
    }

    public function test_invalid_brand_colours_fall_back_to_the_defaults(): void
    {
        // values are written into a <style> block, so anything that isn't a
        // plain colour must be rejected (no CSS injection)
        $this->assertSame('#0b8265', BrandColor::normalize('red;}body{display:none', '#0b8265'));
        $this->assertSame('#d97706', BrandColor::normalize('#12345', '#d97706'));
        $this->assertSame('#d97706', BrandColor::normalize('rgb(0,0,0)', '#d97706'));
    }

    public function test_brand_colours_accept_names_and_hex_with_or_without_hash(): void
    {
        $this->assertSame('red', BrandColor::normalize('red', '#000'));
        $this->assertSame('rebeccapurple', BrandColor::normalize(' RebeccaPurple ', '#000'));
        $this->assertSame('#f59e0b', BrandColor::normalize('F59E0B', '#000'));
        $this->assertSame('#abc', BrandColor::normalize('#ABC', '#000'));
        $this->assertSame('#11223344', BrandColor::normalize('#11223344', '#000'));
        $this->assertSame('#000', BrandColor::normalize('notacolor', '#000'));
        $this->assertSame('#000', BrandColor::normalize('', '#000'));
        $this->assertSame('#000', BrandColor::normalize(null, '#000'));
    }

    public function test_the_shipped_env_example_colours_survive_dotenv_parsing(): void
    {
        // an unquoted "#..." is a comment in .env and would silently become empty
        $values = Dotenv::parse(file_get_contents(base_path('.env.example')));

        $this->assertSame('#365d41', BrandColor::normalize($values['THEME_PRIMARY'] ?? null, 'fallback'));
        $this->assertSame('#a66b35', BrandColor::normalize($values['THEME_SECONDARY'] ?? null, 'fallback'));
    }
}
