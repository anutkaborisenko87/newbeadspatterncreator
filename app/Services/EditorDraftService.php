<?php

namespace App\Services;

use App\Contracts\Services\EditorDraftServiceInterface;
use App\Models\EditorDraft;
use App\Models\Language;
use App\Models\Pattern;
use App\Models\PatternCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EditorDraftService implements EditorDraftServiceInterface
{
    public function __construct(private CategoryNameTranslator $translator) {}

    /**
     * @inheritDoc
     */
    public function destroy(Pattern $pattern, int $userId): void
    {
        abort_unless($pattern->isEditorDraftFor($userId), 404);
        abort_unless(Pattern::whereKey($pattern->getKey())->where('user_id', $userId)
            ->where('published', false)->where('shared', false)->delete(), 404);
    }

    /**
     * @inheritDoc
     */
    public function update(int $userId, array $input): int
    {
        $validated = $this->validateSnapshot($input, $userId);
        return DB::transaction(function () use ($userId, $validated) {
            // Lock the account even when its first draft has yet to be created.
            User::query()->lockForUpdate()->findOrFail($userId);
            $draft = EditorDraft::firstOrNew(['user_id' => $userId]);
            if (!$draft->exists || $validated['version'] > $draft->version) {
                $draft->fill($validated)->save();
            }

            return $draft->version;
        });
    }

    /**
     * @inheritDoc
     */
    public function archive(int $userId, array $input): array
    {
        $validated = $this->validateSnapshot($input, $userId);
        $version = (int) $validated['version'];
        $drawing = $validated['drawing'];
        $preview = $this->validatePreview($input);

        return DB::transaction(function () use ($userId, $version, $drawing, $preview) {
            User::query()->lockForUpdate()->findOrFail($userId);
            $draft = EditorDraft::firstOrNew(['user_id' => $userId]);
            if (Pattern::where('user_id', $userId)->where('pattern_data->editorDraftVersion', (string) $version)->exists()) {
                return $draft->snapshot();
            }
            abort_if($draft->exists && $draft->version > $version, 409);

            $this->createProfileDraft($userId, $version, $drawing, $preview);

            $draft->fill([
                'version' => $version + 1,
                'drawing' => [...$drawing, 'drawnCells' => []],
            ])->save();

            return $draft->snapshot();
        });
    }

    /**
     * @inheritDoc
     */
    public function startFromSaved(Pattern $pattern, int $userId, array $input): void
    {
        abort_unless($pattern->isEditorDraftFor($userId), 404);
        $snapshot = $this->validateSnapshot($input, $userId);
        $preview = $this->validatePreview($input);
        $operation = (int) Validator::make($input, [
            'operation' => ['required', 'integer', 'min:1', 'max:9007199254740990'],
        ])->validate()['operation'];

        DB::transaction(function () use ($pattern, $userId, $snapshot, $preview, $operation) {
            User::query()->lockForUpdate()->findOrFail($userId);
            $saved = Pattern::query()->lockForUpdate()->findOrFail($pattern->getKey());
            abort_unless($saved->isEditorDraftFor($userId), 404);
            if ($operation <= ($saved->pattern_data['editorRestartVersion'] ?? 0)) {
                return;
            }
            abort_if((int) $snapshot['version'] < $saved->editorSnapshot()['version'], 409);

            $version = (int) $snapshot['version'];
            $drawing = $snapshot['drawing'];
            $saved->pattern_data = [...$saved->pattern_data, ...$drawing, 'editorEditVersion' => $version,
                'editorRestartVersion' => $operation, ...$this->previewData($preview, $version)];
            $saved->save();

            $working = EditorDraft::firstOrNew(['user_id' => $userId]);
            if (!empty($working->drawing['drawnCells'])) {
                $this->createProfileDraft($userId, $working->version, $working->drawing);
            }
            $working->fill([
                'version' => max($version, $working->version ?? 0) + 1,
                'drawing' => [...$drawing, 'drawnCells' => []],
            ])->save();
        });
    }

    /**
     * @inheritDoc
     */
    public function updateSaved(Pattern $pattern, int $userId, array $input): int
    {
        abort_unless($pattern->canEditSavedDrawing($userId), 404);
        $validated = $this->validateSnapshot($input, $userId);
        $preview = $this->validatePreview($input);

        return DB::transaction(function () use ($pattern, $userId, $validated, $preview) {
            $draft = Pattern::query()->lockForUpdate()->findOrFail($pattern->getKey());
            abort_unless($draft->canEditSavedDrawing($userId), 404);
            $snapshot = $draft->editorSnapshot();
            $version = $snapshot['version'];
            if ((int) $validated['version'] > $version) {
                $version = (int) $validated['version'];
                $draft->pattern_data = [...$draft->pattern_data, ...$validated['drawing'], 'editorEditVersion' => $version,
                    ...$this->previewData($preview, $version)];
                if ($draft->isPrivateCopy()) {
                    $draft->fill(['preview_image' => null, 'pngLink' => null, 'jpgLink' => null]);
                }
                $draft->save();
            } elseif ((int) $validated['version'] === $version && $preview !== null && $snapshot['previewVersion'] !== $version) {
                $draft->pattern_data = [...$draft->pattern_data, ...$this->previewData($preview, $version)];
                Pattern::withoutTimestamps(fn () => $draft->save());
            }

            return $version;
        });
    }

    /**
     * @inheritDoc
     */
    public function publish(int $userId, array $input, ?string $draftId = null): ?array
    {
        $source = $draftId !== null ? Pattern::find($draftId) : null;
        abort_if($source && ((int) $source->user_id !== $userId || $source->isPrivateCopy()), 404);
        $snapshot = $this->validateSnapshot($input, $userId);
        if (!$snapshot['drawing']['drawnCells']) {
            throw ValidationException::withMessages(['drawing' => __('main.gallery_publication.empty')]);
        }
        $preview = $this->validatePreview($input);
        $createCategory = ($input['category'] ?? null) === 'new';
        $rules = [
            'publicationId' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:255'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category' => $createCategory ? ['required', Rule::in(['new'])] : ['required', 'integer', Rule::exists('pattern_categories', 'id')],
            'publicationMode' => ['sometimes', Rule::in(['new', 'replace'])],
            'publishToGallery' => ['sometimes', 'boolean'],
            'subscribersOnly' => ['sometimes', 'boolean'],
        ];
        if ($createCategory) {
            $rules['categoryName'] = ['bail', 'required', 'string', 'max:255', function ($attribute, $value, $fail) {
                if (strlen($value) > 500) {
                    $fail(__('main.gallery_publication.category_name_too_long'));
                }
            }];
        }
        $fields = Validator::make($input, $rules)->validate();

        $alreadyPublished = fn () => Pattern::where('user_id', $userId)->where('published', true)
            ->where('pattern_data->galleryPublicationId', $fields['publicationId'])
            ->exists();
        if ($alreadyPublished()) {
            return EditorDraft::find($userId)?->snapshot();
        }
        if ($draftId !== null) {
            abort_unless($source?->isEditorDraftFor($userId), 404);
        }

        $translations = $createCategory
            ? $this->translator->translate($fields['categoryName'], app()->getLocale(), Language::getAllEnableLanguages())
            : [];

        return DB::transaction(function () use ($userId, $draftId, $snapshot, $preview, $fields, $createCategory, $translations, $alreadyPublished) {
            User::query()->lockForUpdate()->findOrFail($userId);
            $working = EditorDraft::firstOrNew(['user_id' => $userId]);
            if ($alreadyPublished()) {
                return $working->snapshot();
            }

            $draft = $draftId !== null ? Pattern::query()->lockForUpdate()->findOrFail($draftId) : null;
            if ($draft) {
                abort_unless($draft->isEditorDraftFor($userId), 404);
                abort_if($draft->editorSnapshot()['version'] > $snapshot['version'], 409);
            } else {
                abort_if($working->exists && $working->version > $snapshot['version'], 409);
            }
            $replace = ($fields['publicationMode'] ?? 'new') === 'replace';
            $publication = $draft ?? new Pattern;
            $originalId = $draft?->pattern_data['revisionOf'] ?? null;
            abort_if($replace && !$originalId, 422);
            if ($originalId) {
                $original = Pattern::query()->lockForUpdate()->findOrFail($originalId);
                abort_if($original->publication_blocked, 403, __('pattern_reports.blocked'));
                abort_unless($original->canRevise($userId), 404);
                if ($replace) {
                    $publication = $original;
                }
            }
            if ($createCategory) {
                $category = PatternCategory::create();
                foreach ($translations as $languageId => $title) {
                    $category->translations()->create(['language_id' => $languageId, 'title' => $title]);
                }
                $categoryId = $category->getKey();
            } else {
                $categoryId = $fields['category'];
            }

            $subscribersOnly = $fields['subscribersOnly'] ?? ($replace && $publication->subscribers_only);
            if (isset($fields['photo'])) {
                $disk = $subscribersOnly ? 'local' : 'public';
                $path = $fields['photo']->store('product-photos', $disk);
                abort_if($path === false, 500);
                DB::afterRollBack(fn () => Storage::disk($disk)->delete($path));
                $publication->photo = ($subscribersOnly ? 'private:' : '/storage/').$path;
            }
            $publication->fill([
                'user_id' => $userId,
                'title' => $fields['title'],
                'description' => $fields['description'] ?? null,
                'published' => true,
                'shared' => $fields['publishToGallery'] ?? ($replace && $publication->shared),
                'subscribers_only' => $subscribersOnly,
                'pattern_data' => [
                    ...$snapshot['drawing'],
                    'galleryPublicationId' => $fields['publicationId'],
                    ...$this->previewData($preview, $snapshot['version']),
                ],
            ])->save();
            $publication->category()->sync([$categoryId]);
            if ($replace) {
                $draft->delete();
            }
            if ($draft && !empty($working->drawing['drawnCells'])) {
                $this->createProfileDraft($userId, $working->version, $working->drawing);
            }
            $working->fill([
                'version' => max($working->version ?? 0, $snapshot['version']) + 1,
                'drawing' => [...$snapshot['drawing'], 'drawnCells' => []],
            ])->save();

            return $working->snapshot();
        });
    }

    /**
     * @inheritDoc
     */
    public function preview(Pattern $pattern, int $userId): array
    {
        abort_unless($pattern->isEditorDraftFor($userId), 404);

        return $this->renderPreview($pattern);
    }

    /**
     * @inheritDoc
     */
    public function publishedPreview(Pattern $pattern, ?string $format = null): array
    {
        abort_unless($pattern->isPubliclyShared() && $pattern->audienceAllows(auth()->id()) && $pattern->hasEditorDrawing(), 404);
        if ($format === null) {
            abort_unless($pattern->published && isset($pattern->pattern_data['galleryPublicationId']), 404);
        }

        return $this->renderPreview($pattern, $format);
    }

    /**
     * @inheritDoc
     */
    public function ownedPreview(Pattern $pattern, int $userId, ?string $format = null): array
    {
        abort_unless($pattern->isInPersonalGalleryOf($userId) && $pattern->hasEditorDrawing(), 404);

        return $this->renderPreview($pattern, $format);
    }

    private function renderPreview(Pattern $pattern, ?string $downloadFormat = null): array
    {
        $drawing = $pattern->pattern_data;
        $previewVersion = $drawing['editorPreviewVersion'] ?? null;
        $drawingVersion = $drawing['editorEditVersion'] ?? $drawing['editorDraftVersion'] ?? $previewVersion;
        $offset = !empty($drawing['view']['showBeadPreview']) ? ($drawing['view']['offsetDirection'] ?? 'horizontal') : null;
        $format = $offset ? 'offset-grid' : 'flat-grid';
        $storedPreview = isset($drawing['editorPreview']) && ($drawing['editorPreviewFormat'] ?? null) === $format
            && (int) $previewVersion === (int) $drawingVersion
            ? base64_decode($drawing['editorPreview'], true) : false;
        $outputFormat = $downloadFormat ?? ($storedPreview ? 'jpg' : 'png');
        $writeImage = function () use ($storedPreview, $outputFormat, $drawing, $offset) {
            if ($storedPreview && $outputFormat === 'jpg') {
                echo $storedPreview;
                return;
            }

            $image = $storedPreview ? @imagecreatefromstring($storedPreview) : false;
            $image = $image ?: $this->drawPreview($drawing, $offset);
            if ($outputFormat === 'jpg') {
                imagejpeg($image, null, 95);
            } else {
                imagepng($image);
            }
        };
        return ['writeImage' => $writeImage, 'format' => $outputFormat];
    }

    private function drawPreview(array $drawing, ?string $offset): \GdImage
    {
        $width = max(1, $drawing['gridWidth']);
        $height = max(1, $drawing['gridHeight']);
        $imageWidth = $width + ($offset === 'horizontal' ? 5 : 0);
        $imageHeight = $height + ($offset === 'vertical' && $width > 10 ? 5 : 0);
        $scale = min(320 / $imageWidth, 240 / $imageHeight, 1);
        $image = imagecreatetruecolor((int) ceil($imageWidth * $scale), (int) ceil($imageHeight * $scale));
        imagefill($image, 0, 0, 0xffffff);
        if (!$offset && $scale * 10 >= 1) {
            for ($x = 0; $x <= $width; $x += 10) {
                $column = min(imagesx($image) - 1, (int) round($x * $scale));
                imageline($image, $column, 0, $column, imagesy($image) - 1, $x % 50 === 0 ? 0xcccccc : 0xeeeeee);
            }
            for ($y = 0; $y <= $height; $y += 10) {
                $row = min(imagesy($image) - 1, (int) round($y * $scale));
                imageline($image, 0, $row, imagesx($image) - 1, $row, ($height - $y) % 50 === 0 ? 0xcccccc : 0xeeeeee);
            }
        }
        foreach ($drawing['drawnCells'] as $key => $color) {
            [$x, $y] = array_map(fn ($coordinate) => (int) $coordinate - 20, explode(',', $key));
            [$x, $y] = PatternImageExporter::cellPosition($x, $y, $width, $height, $offset);
            imagefilledrectangle($image,
                (int) floor($x * $scale), (int) floor($y * $scale),
                (int) ceil(($x + 10) * $scale) - 1, (int) ceil(($y + 10) * $scale) - 1,
                hexdec(substr($color, 1)));
        }
        if ($offset && $scale * 10 >= 2) {
            $line = imagecolorallocatealpha($image, 180, 180, 180, 70);
            for ($y = 0; $y < $drawing['gridHeight']; $y += 10) {
                for ($x = 0; $x < $drawing['gridWidth']; $x += 10) {
                    [$left, $top] = PatternImageExporter::cellPosition($x, $y, $width, $height, $offset);
                    imagerectangle($image, (int) round($left * $scale), (int) round($top * $scale),
                        (int) round(($left + 10) * $scale), (int) round(($top + 10) * $scale), $line);
                }
            }
        }

        return $image;
    }

    private function createProfileDraft(int $userId, int $version, array $drawing, ?array $preview = null): void
    {
        Pattern::create([
            'user_id' => $userId,
            'published' => false,
            'shared' => false,
            'pattern_data' => [...$drawing, 'editorDraftVersion' => (string) $version, ...$this->previewData($preview, $version)],
        ]);
    }

    private function validatePreview(array $input): ?array
    {
        $fields = Validator::make($input, [
            'preview' => ['nullable', 'string', 'max:600000'],
            'previewFormat' => ['sometimes', 'in:flat-grid,offset-grid'],
        ])->validate();
        $preview = $fields['preview'] ?? null;
        if ($preview === null) {
            return null;
        }

        $bytes = base64_decode($preview, true);
        $size = $bytes === false ? false : @getimagesizefromstring($bytes);
        if (!$size || $size[2] !== IMAGETYPE_JPEG || $size[0] > 1200 || $size[1] > 900) {
            throw ValidationException::withMessages(['preview' => 'Invalid editor preview.']);
        }

        return ['editorPreview' => $preview, 'editorPreviewFormat' => $fields['previewFormat'] ?? null];
    }

    private function previewData(?array $preview, int $version): array
    {
        return $preview === null ? [] : [...$preview, 'editorPreviewVersion' => $version];
    }

    private function validateSnapshot(array $input, int $userId): array
    {
        abort_unless((string) ($input['owner'] ?? null) === (string) $userId, 403);

        $validated = Validator::make($input, [
            'version' => ['required', 'integer', 'min:1', 'max:9007199254740990'],
            'drawing' => ['required', 'array:gridWidth,gridHeight,drawnCells,view'],
            'drawing.gridWidth' => ['required', 'integer', 'min:0', 'multiple_of:10'],
            'drawing.gridHeight' => ['required', 'integer', 'min:0', 'multiple_of:10'],
            'drawing.drawnCells' => ['present', 'array'],
            'drawing.view' => ['sometimes', 'array:showBeadPreview,offsetDirection,showDictation,bottomUp,leftToRight'],
            'drawing.view.showBeadPreview' => ['required_with:drawing.view', 'boolean'],
            'drawing.view.offsetDirection' => ['required_with:drawing.view', 'in:horizontal,vertical'],
            'drawing.view.showDictation' => ['required_with:drawing.view', 'boolean'],
            'drawing.view.bottomUp' => ['required_with:drawing.view', 'boolean'],
            'drawing.view.leftToRight' => ['required_with:drawing.view', 'boolean'],
        ])->validate();

        $drawing = $validated['drawing'];
        foreach ($drawing['drawnCells'] as $key => $color) {
            if (!preg_match('/^(\d+),(\d+)$/D', (string) $key, $matches)
                || !$this->isGridCoordinate((int) $matches[1], $drawing['gridWidth'])
                || !$this->isGridCoordinate((int) $matches[2], $drawing['gridHeight'])
                || !is_string($color) || !preg_match('/^#[0-9a-f]{6}$/iD', $color)) {
                throw ValidationException::withMessages(['drawing.drawnCells' => 'Invalid grid cell.']);
            }
        }

        return $validated;
    }

    private function isGridCoordinate(int $coordinate, int $size): bool
    {
        return $coordinate >= 20 && $coordinate - 20 < $size && $coordinate % 10 === 0;
    }
}
