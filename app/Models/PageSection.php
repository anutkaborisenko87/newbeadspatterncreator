<?php

namespace App\Models;

use App\Models\Traits\Translate;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

#[Guarded(['id', 'created_at', 'updated_at'])]
class PageSection extends Model
{
    use Translate;

    protected $casts = ['shared_content' => 'array'];

    public static function sharedFields(string $slug): array
    {
        return config("page_sections.{$slug}.shared_fields", []);
    }

    public function sharedContent(): array
    {
        $fields = self::sharedFields($this->slug);
        if ($fields === []) {
            return [];
        }

        if ($this->shared_content !== null) {
            return Arr::undot(Arr::only(Arr::dot($this->shared_content), $fields));
        }

        if (!$this->exists) {
            return [];
        }

        $values = [];
        $translations = $this->translations()
            ->join('languages', 'languages.id', '=', 'page_section_langs.language_id')
            ->orderByDesc('languages.default')->orderBy('languages.id')->orderBy('page_section_langs.id')
            ->pluck('page_section_langs.translation');

        foreach ($translations as $translation) {
            $translated = Arr::dot(json_decode($translation, true, flags: JSON_THROW_ON_ERROR));
            $values += Arr::only(array_filter($translated, fn ($value) => filled($value)), $fields);
        }

        return Arr::undot($values);
    }

    public function saveWithTranslations(array $data): static
    {
        return $this->getConnection()->transaction(function () use ($data): static {
            $stored = $this->exists
                ? $this->newQuery()->whereKey($this->getKey())->lockForUpdate()->firstOrFail()
                : null;

            $this->slug = $data['slug'];

            if ($this->isDirty('slug')) {
                $this->validation_rules = json_encode(
                    config("page_sections.{$this->slug}.validation_rules", []),
                    JSON_THROW_ON_ERROR,
                );
            }

            $sharedFields = self::sharedFields($this->slug);
            if ($sharedFields !== []) {
                $previous = $stored?->slug === $this->slug ? $stored->sharedContent() : [];
                $submitted = Arr::only(Arr::dot($data['shared_content'] ?? []), $sharedFields);
                $this->shared_content = Arr::undot(array_replace(Arr::dot($previous), $submitted));
            } elseif ($this->isDirty('slug')) {
                $this->shared_content = null;
            }

            $this->save();

            foreach ($data['translations'] ?? [] as $languageId => $fields) {
                $translation = $this->translations()->firstOrNew(['language_id' => $languageId]);
                $existing = json_decode($translation->translation ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                $localized = Arr::undot(Arr::except(Arr::dot($fields), $sharedFields));
                $translation->translation = json_encode(array_replace_recursive($existing, $localized), JSON_THROW_ON_ERROR);
                $translation->save();
            }

            return $this;
        });
    }
}
