<?php

namespace App\Services\Ecommerce;

use App\Models\Product;
use App\Support\ImageOptimizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductContentService
{
    public function storeProductCardImages(Request $request, Product $product): void
    {
        $updates = [];

        if ($request->hasFile('card_image')) {
            if ($product->card_image_path) {
                Storage::disk('public')->delete($product->card_image_path);
            }

            $updates['card_image_path'] = ImageOptimizer::storeOptimized($request->file('card_image'), 'product-cards', 'public', 800, 82);
        } elseif ($request->boolean('remove_card_image') && $product->card_image_path) {
            Storage::disk('public')->delete($product->card_image_path);
            $updates['card_image_path'] = null;
        }

        if ($request->hasFile('card_hover_image')) {
            if ($product->card_hover_image_path) {
                Storage::disk('public')->delete($product->card_hover_image_path);
            }

            $updates['card_hover_image_path'] = ImageOptimizer::storeOptimized($request->file('card_hover_image'), 'product-cards', 'public', 800, 82);
        } elseif ($request->boolean('remove_card_hover_image') && $product->card_hover_image_path) {
            Storage::disk('public')->delete($product->card_hover_image_path);
            $updates['card_hover_image_path'] = null;
        }

        if ($updates) {
            $product->forceFill($updates)->save();
        }
    }

    public function prepareProductTags(Request $request): array
    {
        $tags = $request->input('tags', []);
        $tags = is_array($tags) ? $tags : [];

        if ($request->hasFile('tag_images')) {
            foreach ($request->file('tag_images') as $index => $file) {
                if (! $file) {
                    continue;
                }

                if (! isset($tags[$index]) || ! is_array($tags[$index])) {
                    $tags[$index] = [];
                }

                $tags[$index]['icon'] = ImageOptimizer::storeOptimized($file, 'tags', 'public', 400, 82);
            }
        }

        return collect($tags)
            ->filter(fn ($tag) => is_array($tag) && trim((string) ($tag['text'] ?? '')) !== '')
            ->map(fn ($tag) => [
                'icon' => trim((string) ($tag['icon'] ?? '')),
                'text' => trim((string) ($tag['text'] ?? '')),
            ])
            ->values()
            ->all();
    }

    private function transformSectionValidationRules(): array
    {
        return [
            'transform_description' => ['nullable', 'string', 'max:1000'],
            'transform_main_image' => ['nullable', 'string', 'max:255'],
            'transform_main_image_file' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
            'transform_before_image' => ['nullable', 'string', 'max:255'],
            'transform_before_image_file' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
            'transform_before_label' => ['nullable', 'string', 'max:100'],
            'transform_before_sublabel' => ['nullable', 'string', 'max:150'],
            'transform_after_image' => ['nullable', 'string', 'max:255'],
            'transform_after_image_file' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
            'transform_after_label' => ['nullable', 'string', 'max:100'],
            'transform_after_sublabel' => ['nullable', 'string', 'max:150'],
            'transform_results' => ['nullable', 'array'],
            'transform_results.*.image' => ['nullable', 'string', 'max:255'],
            'transform_results.*.title' => ['nullable', 'string', 'max:150'],
            'transform_results.*.description' => ['nullable', 'string', 'max:1000'],
            'transform_results.*.week' => ['nullable', 'string', 'max:80'],
            'transform_result_images' => ['nullable', 'array'],
            'transform_result_images.*' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'benefits_cards' => ['nullable', 'array'],
            'benefits_cards.*.title' => ['nullable', 'string', 'max:150'],
            'benefits_cards.*.description' => ['nullable', 'string', 'max:1000'],
            'benefits_card_images' => ['nullable', 'array'],
            'benefits_card_images.*' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'problem_heading' => ['nullable', 'string', 'max:255'],
            'problem_title' => ['nullable', 'string', 'max:500'],
            'problem_subtitle' => ['nullable', 'string', 'max:1000'],
            'problem_cards' => ['nullable', 'array'],
            'problem_cards.*.title' => ['nullable', 'string', 'max:150'],
            'problem_cards.*.description' => ['nullable', 'string', 'max:1000'],
            'problem_card_images' => ['nullable', 'array'],
            'problem_card_images.*' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'features_heading' => ['nullable', 'string', 'max:255'],
            'features_title' => ['nullable', 'string', 'max:500'],
            'features_subtitle' => ['nullable', 'string', 'max:1000'],
            'features_items' => ['nullable', 'array'],
            'features_item_images' => ['nullable', 'array'],
            'features_item_images.*' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'features_comparison_title' => ['nullable', 'string', 'max:255'],
            'features_comparison_rows' => ['nullable', 'array'],
            'formula_eyebrow' => ['nullable', 'string', 'max:255'],
            'formula_heading' => ['nullable', 'string', 'max:500'],
            'formula_subheading' => ['nullable', 'string', 'max:255'],
            'formula_tag' => ['nullable', 'string', 'max:255'],
            'formula_bg_word' => ['nullable', 'string', 'max:50'],
            'formula_image' => ['nullable', 'string', 'max:255'],
            'formula_image_file' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
            'formula_stat_left_num' => ['nullable', 'string', 'max:50'],
            'formula_stat_left_title' => ['nullable', 'string', 'max:150'],
            'formula_stat_left_sub' => ['nullable', 'string', 'max:150'],
            'formula_stat_right_num' => ['nullable', 'string', 'max:50'],
            'formula_stat_right_title' => ['nullable', 'string', 'max:150'],
            'formula_stat_right_sub' => ['nullable', 'string', 'max:150'],
            'formula_badges' => ['nullable', 'array'],
            'formula_caption' => ['nullable', 'string', 'max:500'],
            'formula_button_primary_text' => ['nullable', 'string', 'max:100'],
            'formula_button_primary_url' => ['nullable', 'string', 'max:255'],
            'formula_button_secondary_text' => ['nullable', 'string', 'max:100'],
            'formula_button_secondary_url' => ['nullable', 'string', 'max:255'],
            'formula_footnote' => ['nullable', 'string', 'max:255'],
            'banner_image' => ['nullable', 'string', 'max:255'],
            'banner_image_file' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
            'faq_title' => ['nullable', 'string', 'max:255'],
            'faqs' => ['nullable', 'array'],
        ];
    }

    public function unsetTransformSectionFields(array &$validated): void
    {
        foreach (array_keys($this->transformSectionValidationRules()) as $field) {
            unset($validated[$field]);
        }
    }

    public function saveTransformSectionContent(Request $request, Product $product): void
    {
        $mainImage = trim((string) $request->input('transform_main_image', '')) ?: null;

        if ($request->hasFile('transform_main_image_file')) {
            $this->deleteTransformImage($product->transform_main_image);
            $mainImage = ImageOptimizer::storeOptimized($request->file('transform_main_image_file'), 'product-transforms', 'public', 1200, 82);
        }

        $beforeImage = trim((string) $request->input('transform_before_image', '')) ?: null;
        if ($request->hasFile('transform_before_image_file')) {
            $this->deleteTransformImage($product->transform_before_image);
            $beforeImage = ImageOptimizer::storeOptimized($request->file('transform_before_image_file'), 'product-transforms', 'public', 1000, 82);
        }

        $afterImage = trim((string) $request->input('transform_after_image', '')) ?: null;
        if ($request->hasFile('transform_after_image_file')) {
            $this->deleteTransformImage($product->transform_after_image);
            $afterImage = ImageOptimizer::storeOptimized($request->file('transform_after_image_file'), 'product-transforms', 'public', 1000, 82);
        }

        $results = $request->input('transform_results', []);
        $results = is_array($results) ? $results : [];

        if ($request->hasFile('transform_result_images')) {
            foreach ($request->file('transform_result_images') as $index => $file) {
                if (! $file) {
                    continue;
                }

                if (! isset($results[$index]) || ! is_array($results[$index])) {
                    $results[$index] = [];
                }

                $results[$index]['image'] = ImageOptimizer::storeOptimized($file, 'product-transforms/results', 'public', 800, 82);
            }
        }

        $results = collect($results)
            ->filter(fn ($result) => is_array($result) && (
                trim((string) ($result['image'] ?? '')) !== '' ||
                trim((string) ($result['title'] ?? '')) !== '' ||
                trim((string) ($result['description'] ?? '')) !== '' ||
                trim((string) ($result['week'] ?? '')) !== ''
            ))
            ->map(fn ($result) => [
                'image' => trim((string) ($result['image'] ?? '')),
                'title' => trim((string) ($result['title'] ?? '')),
                'description' => trim((string) ($result['description'] ?? '')),
                'week' => trim((string) ($result['week'] ?? '')),
            ])
            ->values()
            ->all();

        $keptImages = collect($results)->pluck('image')->filter()->all();
        collect($product->transform_results ?? [])
            ->pluck('image')
            ->filter(fn ($path) => $path && ! in_array($path, $keptImages, true))
            ->each(fn ($path) => $this->deleteTransformImage($path));

        $product->forceFill([
            'transform_description' => trim((string) $request->input('transform_description', '')) ?: null,
            'transform_main_image' => $mainImage,
            'transform_before_image' => $beforeImage,
            'transform_before_label' => trim((string) $request->input('transform_before_label', '')) ?: null,
            'transform_before_sublabel' => trim((string) $request->input('transform_before_sublabel', '')) ?: null,
            'transform_after_image' => $afterImage,
            'transform_after_label' => trim((string) $request->input('transform_after_label', '')) ?: null,
            'transform_after_sublabel' => trim((string) $request->input('transform_after_sublabel', '')) ?: null,
            'transform_results' => $results,
        ])->save();
    }

    public function saveBenefitsCardsContent(Request $request, Product $product): void
    {
        $cards = $request->input('benefits_cards', []);
        $cards = is_array($cards) ? $cards : [];
        $deletions = $request->input('delete_benefits_card_icon', []);

        foreach ($deletions as $index => $shouldDelete) {
            if ($shouldDelete == '1' && isset($cards[$index])) {
                $cards[$index]['icon'] = '';
            }
        }

        if ($request->hasFile('benefits_card_images')) {
            foreach ($request->file('benefits_card_images') as $index => $file) {
                if (! $file) {
                    continue;
                }

                if (! isset($cards[$index]) || ! is_array($cards[$index])) {
                    $cards[$index] = [];
                }

                $cards[$index]['icon'] = ImageOptimizer::storeOptimized($file, 'product-benefits', 'public', 600, 82);
            }
        }

        $cards = collect($cards)
            ->filter(fn ($card) => is_array($card) && (
                trim((string) ($card['icon'] ?? '')) !== '' ||
                trim((string) ($card['title'] ?? '')) !== '' ||
                trim((string) ($card['description'] ?? '')) !== ''
            ))
            ->map(fn ($card) => [
                'icon' => trim((string) ($card['icon'] ?? '')),
                'title' => trim((string) ($card['title'] ?? '')),
                'description' => trim((string) ($card['description'] ?? '')),
            ])
            ->values()
            ->all();

        $keptImages = collect($cards)->pluck('icon')->filter()->all();
        collect($product->benefits_cards ?? [])
            ->pluck('icon')
            ->filter(fn ($path) => $path && ! in_array($path, $keptImages, true))
            ->each(fn ($path) => $this->deleteTransformImage($path));

        $product->forceFill([
            'benefits_cards' => $cards,
        ])->save();
    }

    public function saveProblemSectionContent(Request $request, Product $product): void
    {
        $cards = $request->input('problem_cards', []);
        $cards = is_array($cards) ? $cards : [];
        $deletions = $request->input('delete_problem_card_icon', []);

        foreach ($deletions as $index => $shouldDelete) {
            if ($shouldDelete == '1' && isset($cards[$index])) {
                $cards[$index]['icon'] = '';
            }
        }

        if ($request->hasFile('problem_card_images')) {
            foreach ($request->file('problem_card_images') as $index => $file) {
                if (! $file) {
                    continue;
                }

                if (! isset($cards[$index]) || ! is_array($cards[$index])) {
                    $cards[$index] = [];
                }

                $cards[$index]['icon'] = ImageOptimizer::storeOptimized($file, 'product-problems', 'public', 600, 82);
            }
        }

        $cards = collect($cards)
            ->filter(fn ($card) => is_array($card) && (
                trim((string) ($card['icon'] ?? '')) !== '' ||
                trim((string) ($card['title'] ?? '')) !== '' ||
                trim((string) ($card['description'] ?? '')) !== ''
            ))
            ->map(fn ($card) => [
                'icon' => trim((string) ($card['icon'] ?? '')),
                'title' => trim((string) ($card['title'] ?? '')),
                'description' => trim((string) ($card['description'] ?? '')),
            ])
            ->values()
            ->all();

        $keptImages = collect($cards)->pluck('icon')->filter()->all();
        collect($product->problem_cards ?? [])
            ->pluck('icon')
            ->filter(fn ($path) => $path && ! in_array($path, $keptImages, true))
            ->each(fn ($path) => $this->deleteTransformImage($path));

        $product->forceFill([
            'problem_heading' => $request->input('problem_heading'),
            'problem_title' => $request->input('problem_title'),
            'problem_subtitle' => $request->input('problem_subtitle'),
            'problem_cards' => $cards,
        ])->save();
    }

    public function saveFeaturesSectionContent(Request $request, Product $product): void
    {
        $items = $request->input('features_items', []);
        $items = is_array($items) ? $items : [];
        $deletions = $request->input('delete_features_item_icon', []);

        foreach ($deletions as $index => $shouldDelete) {
            if ($shouldDelete == '1' && isset($items[$index])) {
                $items[$index]['icon'] = '';
            }
        }

        if ($request->hasFile('features_item_images')) {
            foreach ($request->file('features_item_images') as $index => $file) {
                if (! $file) {
                    continue;
                }

                if (! isset($items[$index]) || ! is_array($items[$index])) {
                    $items[$index] = [];
                }

                $items[$index]['icon'] = ImageOptimizer::storeOptimized($file, 'product-features', 'public', 600, 82);
            }
        }

        $items = collect($items)
            ->filter(fn ($item) => is_array($item) && (
                trim((string) ($item['icon'] ?? '')) !== '' ||
                trim((string) ($item['title'] ?? '')) !== '' ||
                trim((string) ($item['description'] ?? '')) !== ''
            ))
            ->map(fn ($item) => [
                'icon' => trim((string) ($item['icon'] ?? '')),
                'title' => trim((string) ($item['title'] ?? '')),
                'description' => trim((string) ($item['description'] ?? '')),
            ])
            ->values()
            ->all();

        $keptImages = collect($items)->pluck('icon')->filter()->all();
        collect($product->features_items ?? [])
            ->pluck('icon')
            ->filter(fn ($path) => $path && ! in_array($path, $keptImages, true))
            ->each(fn ($path) => $this->deleteTransformImage($path));

        $comparisonRows = $request->input('features_comparison_rows', []);
        $comparisonRows = is_array($comparisonRows) ? $comparisonRows : [];
        $comparisonRows = collect($comparisonRows)
            ->filter(fn ($row) => is_array($row) && trim((string) ($row['feature'] ?? '')) !== '')
            ->map(fn ($row) => [
                'feature' => trim((string) ($row['feature'] ?? '')),
                'us' => trim((string) ($row['us'] ?? 'yes')),
                'others' => trim((string) ($row['others'] ?? 'no')),
            ])
            ->values()
            ->all();

        $product->forceFill([
            'features_heading' => trim((string) $request->input('features_heading', '')) ?: null,
            'features_title' => trim((string) $request->input('features_title', '')) ?: null,
            'features_subtitle' => trim((string) $request->input('features_subtitle', '')) ?: null,
            'features_items' => ! empty($items) ? $items : null,
            'features_comparison_title' => trim((string) $request->input('features_comparison_title', '')) ?: null,
            'features_comparison_rows' => ! empty($comparisonRows) ? $comparisonRows : null,
        ])->save();
    }

    public function saveFormulaSectionContent(Request $request, Product $product): void
    {
        $formulaImage = trim((string) $request->input('formula_image', '')) ?: null;
        if ($request->hasFile('formula_image_file')) {
            $this->deleteTransformImage($product->formula_image);
            $formulaImage = ImageOptimizer::storeOptimized($request->file('formula_image_file'), 'product-formula', 'public', 1200, 82);
        }

        $badges = $request->input('formula_badges', []);
        $badges = is_array($badges) ? array_values(array_filter(array_map('trim', $badges))) : null;

        $product->forceFill([
            'formula_eyebrow' => trim((string) $request->input('formula_eyebrow', '')) ?: null,
            'formula_heading' => trim((string) $request->input('formula_heading', '')) ?: null,
            'formula_subheading' => trim((string) $request->input('formula_subheading', '')) ?: null,
            'formula_tag' => trim((string) $request->input('formula_tag', '')) ?: null,
            'formula_bg_word' => trim((string) $request->input('formula_bg_word', '')) ?: null,
            'formula_image' => $formulaImage,
            'formula_stat_left_num' => trim((string) $request->input('formula_stat_left_num', '')) ?: null,
            'formula_stat_left_title' => trim((string) $request->input('formula_stat_left_title', '')) ?: null,
            'formula_stat_left_sub' => trim((string) $request->input('formula_stat_left_sub', '')) ?: null,
            'formula_stat_right_num' => trim((string) $request->input('formula_stat_right_num', '')) ?: null,
            'formula_stat_right_title' => trim((string) $request->input('formula_stat_right_title', '')) ?: null,
            'formula_stat_right_sub' => trim((string) $request->input('formula_stat_right_sub', '')) ?: null,
            'formula_badges' => ! empty($badges) ? $badges : null,
            'formula_caption' => trim((string) $request->input('formula_caption', '')) ?: null,
            'formula_button_primary_text' => trim((string) $request->input('formula_button_primary_text', '')) ?: null,
            'formula_button_primary_url' => trim((string) $request->input('formula_button_primary_url', '')) ?: null,
            'formula_button_secondary_text' => trim((string) $request->input('formula_button_secondary_text', '')) ?: null,
            'formula_button_secondary_url' => trim((string) $request->input('formula_button_secondary_url', '')) ?: null,
            'formula_footnote' => trim((string) $request->input('formula_footnote', '')) ?: null,
        ])->save();
    }

    public function saveFaqContent(Request $request, Product $product): void
    {
        $faqs = $request->input('faqs', []);
        $faqs = is_array($faqs) ? $faqs : [];

        $cleanedFaqs = collect($faqs)
            ->filter(fn ($faq) => is_array($faq) && (
                trim((string) ($faq['question'] ?? '')) !== '' ||
                trim((string) ($faq['answer'] ?? '')) !== ''
            ))
            ->map(fn ($faq) => [
                'question' => trim((string) ($faq['question'] ?? '')),
                'answer' => trim((string) ($faq['answer'] ?? '')),
            ])
            ->values()
            ->all();

        $product->forceFill([
            'faq_title' => trim((string) $request->input('faq_title', '')) ?: null,
            'faqs' => ! empty($cleanedFaqs) ? $cleanedFaqs : null,
        ])->save();
    }

    public function saveBannerImageContent(Request $request, Product $product): void
    {
        $bannerImage = trim((string) $request->input('banner_image', '')) ?: null;
        if ($request->hasFile('banner_image_file')) {
            $this->deleteTransformImage($product->banner_image);
            $bannerImage = ImageOptimizer::storeOptimized($request->file('banner_image_file'), 'product-banner', 'public', 1400, 82);
        } elseif ($request->input('delete_banner_image') == '1') {
            $this->deleteTransformImage($product->banner_image);
            $bannerImage = null;
        }

        $product->forceFill([
            'banner_image' => $bannerImage,
        ])->save();
    }

    public function deleteTransformImage(?string $path): void
    {
        if ($path && ! Str::startsWith($path, ['img/', 'assets/'])) {
            Storage::disk('public')->delete($path);
        }
    }

    private function problemSolutionValidationRules(): array
    {
        return [
            'ps_brand_title' => ['nullable', 'string', 'max:255'],
            'ps_product_title' => ['nullable', 'string', 'max:255'],
            'ps_tagline_items' => ['nullable', 'array'],
            'ps_tagline_items.*' => ['nullable', 'string', 'max:120'],
            'ps_left_label' => ['nullable', 'string', 'max:255'],
            'ps_left_cards' => ['nullable', 'array'],
            'ps_left_cards.*.title' => ['nullable', 'string', 'max:120'],
            'ps_left_cards.*.text' => ['nullable', 'string', 'max:255'],
            'ps_left_cards.*.icon' => ['nullable', 'string', 'max:255'],
            'ps_left_card_images' => ['nullable', 'array'],
            'ps_left_card_images.*' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'ps_center_image' => ['nullable', 'string', 'max:255'],
            'ps_center_image_file' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:4096'],
            'ps_right_label' => ['nullable', 'string', 'max:255'],
            'ps_right_cards' => ['nullable', 'array'],
            'ps_right_cards.*.title' => ['nullable', 'string', 'max:120'],
            'ps_right_cards.*.text' => ['nullable', 'string', 'max:255'],
            'ps_right_cards.*.icon' => ['nullable', 'string', 'max:255'],
            'ps_right_card_images' => ['nullable', 'array'],
            'ps_right_card_images.*' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'ps_shelf_left_image' => ['nullable', 'string', 'max:255'],
            'ps_shelf_left_image_file' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'ps_shelf_right_image' => ['nullable', 'string', 'max:255'],
            'ps_shelf_right_image_file' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ];
    }

    public function unsetProblemSolutionFields(array &$validated): void
    {
        foreach (array_keys($this->problemSolutionValidationRules()) as $field) {
            unset($validated[$field]);
        }
    }

    public function saveProblemSolutionContent(Request $request, Product $product): void
    {
        $updates = [
            'ps_brand_title' => trim((string) $request->input('ps_brand_title', '')) ?: null,
            'ps_product_title' => trim((string) $request->input('ps_product_title', '')) ?: null,
            'ps_tagline_items' => $this->prepareProblemSolutionTagline($request->input('ps_tagline_items', [])),
            'ps_left_label' => trim((string) $request->input('ps_left_label', '')) ?: null,
            'ps_left_cards' => $this->prepareProblemSolutionCards($request, 'ps_left_cards', 'ps_left_card_images'),
            'ps_center_image' => $request->input('ps_center_image'),
            'ps_right_label' => trim((string) $request->input('ps_right_label', '')) ?: null,
            'ps_right_cards' => $this->prepareProblemSolutionCards($request, 'ps_right_cards', 'ps_right_card_images'),
            'ps_shelf_left_image' => $request->input('ps_shelf_left_image'),
            'ps_shelf_right_image' => $request->input('ps_shelf_right_image'),
        ];

        $this->replaceProblemSolutionImage($request, $product, $updates, 'ps_center_image', 'ps_center_image_file');
        $this->replaceProblemSolutionImage($request, $product, $updates, 'ps_shelf_left_image', 'ps_shelf_left_image_file');
        $this->replaceProblemSolutionImage($request, $product, $updates, 'ps_shelf_right_image', 'ps_shelf_right_image_file');

        $product->forceFill($updates)->save();
    }

    public function prepareProblemSolutionTagline(array $items): array
    {
        return collect($items)
            ->map(fn ($item) => trim((string) $item))
            ->filter()
            ->values()
            ->all();
    }

    public function prepareProblemSolutionCards(Request $request, string $field, string $fileField): array
    {
        $cards = $request->input($field, []);
        $cards = is_array($cards) ? $cards : [];

        if ($request->hasFile($fileField)) {
            foreach ($request->file($fileField) as $index => $file) {
                if (! $file) {
                    continue;
                }

                if (! isset($cards[$index]) || ! is_array($cards[$index])) {
                    $cards[$index] = [];
                }

                $cards[$index]['icon'] = ImageOptimizer::storeOptimized($file, 'problem-solution', 'public', 600, 82);
            }
        }

        return collect($cards)
            ->filter(fn ($card) => is_array($card) && (
                trim((string) ($card['title'] ?? '')) !== '' ||
                trim((string) ($card['text'] ?? '')) !== '' ||
                trim((string) ($card['icon'] ?? '')) !== ''
            ))
            ->map(fn ($card) => [
                'icon' => trim((string) ($card['icon'] ?? '')),
                'title' => trim((string) ($card['title'] ?? '')),
                'text' => trim((string) ($card['text'] ?? '')),
            ])
            ->values()
            ->all();
    }

    public function replaceProblemSolutionImage(Request $request, Product $product, array &$updates, string $column, string $fileField): void
    {
        if (! $request->hasFile($fileField)) {
            $updates[$column] = trim((string) ($updates[$column] ?? '')) ?: null;

            return;
        }

        if ($product->{$column}) {
            Storage::disk('public')->delete($product->{$column});
        }

        $updates[$column] = ImageOptimizer::storeOptimized($request->file($fileField), 'problem-solution', 'public', 1200, 82);
    }

    public function defaultProblemSolutionContent(): array
    {
        return [
            'brand_title' => 'Nutribuddy',
            'product_title' => 'Immunity Booster Gummies',
            'tagline_items' => ['Daily Nutrition', 'Stronger Immunity', 'Healthier You'],
            'left_label' => "Power Of\nNature",
            'left_cards' => [
                ['icon' => 'img/haldi.webp', 'title' => 'TURMERIC', 'text' => "Fights germs &\nsupports immunity"],
                ['icon' => 'img/Amla.webp', 'title' => 'AMLA', 'text' => "Rich in Vitamin C,\nstrengthens body defenses"],
                ['icon' => 'img/adrak.png', 'title' => 'GINGER', 'text' => "Soothes throat &\nhelps fight infections"],
            ],
            'center_image' => 'img/product2.png',
            'right_label' => "Daily Goodness\nIn Every Gummy!",
            'right_cards' => [
                ['icon' => 'img/new-btn-2.png', 'title' => 'VITAMINS & MINERALS', 'text' => 'Daily nutrition to build strong immunity'],
                ['icon' => 'img/bb1.png', 'title' => 'NATURAL & SAFE', 'text' => 'Made with natural ingredients'],
                ['icon' => 'img/c4.png', 'title' => 'YUMMY & FUN', 'text' => 'Delicious gummies kids will love'],
                ['icon' => 'img/new-btn-3.png', 'title' => 'MODERN SCIENCE', 'text' => 'Formulated with care and research'],
            ],
            'shelf_left_image' => 'img/Amla.webp',
            'shelf_right_image' => 'img/haldi.webp',
        ];
    }
}
