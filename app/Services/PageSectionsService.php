<?php

namespace App\Services;

use App\Contracts\Services\PageSectionsServiceInterface;
use App\Models\PageSection;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PageSectionsService implements PageSectionsServiceInterface
{

    public function __construct(private Collection $pageSections)
    {
    }

    /**
     * @inheritDoc
     */
    public function getPageSections(): Collection
    {
        $this->pageSections = $this->pageSections
            ->map(function (PageSection $item) {
                $translation = Arr::dot(json_decode($item->translate?->translation ?? '{}', true) ?? []);
                $content = array_replace(
                    Arr::except($translation, PageSection::sharedFields($item->slug)),
                    Arr::dot($item->sharedContent()),
                );

                return [
                    'slug' => $item->slug,
                    ... $this->parseSectionRules(
                        json_decode($item->validation_rules, true),
                        array_replace_recursive(
                            config("page_sections.{$item->slug}.defaults", []),
                            Arr::undot(array_filter($content, fn ($value) => $value !== null)),
                        ),
                    )
                ];
            });

        return $this->pageSections;
    }

    /**
     * @param array $rules
     * @param array $translation
     * @return Collection
     */
    private function parseSectionRules(array $rules, array $translation): Collection
    {
        $result = [];
        foreach ($rules as $key => $rule) {
            switch ($rule) {
                case 'string':
                case 'text':
                case 'text_editor':
                    $result[$key] = $translation[$key] ?? null;
                    break;
                case is_array($rule):
                    $result[$key] = $this->parseSectionRules($rule, $translation[$key] ?? []);
                    break;
                case 'function':
                    $result[$key] = $this->parseSectionFunction($translation[$key] ?? '');
                    break;

                default: break;
            }
        }

        return collect($result);
    }

    private function parseSectionFunction($functionName)
    {
        return function_exists($functionName) ? $functionName() : [];
    }

    /**
     * @inheritDoc
     */
    public function getGalleryAuthorSection(string $userId): array
    {
        $decodedUserId = decodeModelId($userId);
        if (!$decodedUserId) throw new NotFoundHttpException(__('main.wrong_user_id'));
        $author = User::findOrFail($decodedUserId);
        return [
            'slug' => 'gallery_author_section',
            'title' => __('main.gallery_author_title'),
            'author_name' => $author->login
        ];
    }

    /**
     * @inheritDoc
     */
    public static function getProfileTitleSection(): array
    {
        return [
            'slug' => 'profile_title_section',
            'title' => __('main.profile_title')
        ];
    }

    /**
     * @inheritDoc
     */
    public static function getProfileUserSection(User $user): array
    {
        return [
            'slug' => 'profile_user_section',
            'name_title' => __('main.profile_user_title'),
            'user_name' => $user->firstName . ' ' . $user->lastName,
            'login_title' => __('main.profile_user_login'),
            'user_login' => $user->login,
            'email_title' => __('main.profile_user_email'),
            'user_email' => $user->email
        ];
    }
}
