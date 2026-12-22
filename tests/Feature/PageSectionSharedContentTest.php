<?php

namespace Tests\Feature;

use App\Filament\Support\SectionFormBuilder;
use App\Models\Language;
use App\Models\Page;
use App\Models\PageSection;
use App\Services\PageSectionsService;
use Database\Seeders\LanguageSeeder;
use Filament\Schemas\Components\Tabs;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageSectionSharedContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_config_places_shared_fields_outside_language_tabs(): void
    {
        $this->seed(LanguageSeeder::class);

        [$url, $articles, $tabs] = SectionFormBuilder::build('popular_blog_section');
        $this->assertSame('shared_content.blog_url', $url->getName());
        $this->assertSame('shared_content.articles', $articles->getName());
        $this->assertInstanceOf(Tabs::class, $tabs);
        $this->assertCount(2, $tabs->getDefaultChildComponents());
        foreach ($tabs->getDefaultChildComponents() as $tab) {
            $fields = array_map(fn ($field) => $field->getName(), $tab->getDefaultChildComponents());
            $this->assertCount(2, $fields);
            $this->assertMatchesRegularExpression('/^translations\.\d+\.title$/', $fields[0]);
            $this->assertMatchesRegularExpression('/^translations\.\d+\.blog_link_label$/', $fields[1]);
        }

        [$category, $sort, $items, $galleryTabs] = SectionFormBuilder::build('gallery_page_section');
        $this->assertSame('shared_content.category_select.category_select_items', $category->getName());
        $this->assertSame('shared_content.sort_select.sort_select_items', $sort->getName());
        $this->assertSame('shared_content.gallery_items', $items->getName());
        $this->assertInstanceOf(Tabs::class, $galleryTabs);
    }

    public function test_shared_values_use_legacy_defaults_and_can_be_changed_or_cleared_for_all_languages(): void
    {
        $this->seed(LanguageSeeder::class);
        $english = Language::where('slug', 'en')->sole();
        $ukrainian = Language::where('slug', 'uk')->sole();
        $slug = 'popular_blog_section';
        $page = Page::create(['slug' => 'home', 'home' => true]);
        $section = PageSection::create([
            'page_id' => $page->id,
            'slug' => $slug,
            'validation_rules' => json_encode(config("page_sections.{$slug}.validation_rules")),
        ]);
        foreach ([$english->id => ['Blog', '/en/blog'], $ukrainian->id => ['Блог', '/blog']] as $languageId => [$title, $url]) {
            $section->translations()->create([
                'language_id' => $languageId,
                'translation' => json_encode(['title' => $title, 'blog_url' => $url]),
            ]);
        }

        $content = function (int $languageId) use ($section) {
            $record = $section->fresh();
            $record->setRelation('translate', $record->translate($languageId)->first());

            return (new PageSectionsService(collect([$record])))->getPageSections()->sole();
        };

        $this->assertSame(['blog_url' => '/blog'], $section->sharedContent());
        $this->assertSame('/blog', $content($english->id)['blog_url']);
        $section->saveWithTranslations([
            'slug' => $slug,
            'shared_content' => ['blog_url' => '/news', 'title' => 'Ignored'],
            'translations' => [$english->id => ['title' => 'News', 'blog_url' => '/ignored']],
        ]);
        $this->assertSame(['blog_url' => '/news'], $section->fresh()->shared_content);
        $this->assertSame('/news', $content($english->id)['blog_url']);
        $this->assertSame('/news', $content($ukrainian->id)['blog_url']);
        $this->assertSame('News', $content($english->id)['title']);
        $this->assertSame('Блог', $content($ukrainian->id)['title']);

        $section->saveWithTranslations(['slug' => $slug, 'shared_content' => ['blog_url' => null]]);
        $this->assertNull($content($english->id)['blog_url']);
        $this->assertNull($content($ukrainian->id)['blog_url']);
    }
}
