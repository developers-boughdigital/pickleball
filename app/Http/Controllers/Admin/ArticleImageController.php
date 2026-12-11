<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Article;
use App\Support\Articles\DraftFailed;
use App\Support\Articles\FeaturedImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The editor's "Generate with Gemini" and "Find a photo" buttons. Answers in JSON. */
class ArticleImageController extends Controller
{
    public function generate(Article $article, FeaturedImage $images): JsonResponse
    {
        return $this->attempt(function () use ($article, $images) {
            $image = $images->generate($article);
            ActivityLog::record('article.image_generated', "Generated a featured image for {$article->title}");

            return $image;
        });
    }

    public function search(Request $request, Article $article, FeaturedImage $images): JsonResponse
    {
        $words = $request->validate(['search' => ['nullable', 'string', 'max:80']])['search'] ?? null;

        return $this->attempt(fn () => $images->search($article, $words));
    }

    public function pick(Request $request, Article $article, FeaturedImage $images): JsonResponse
    {
        $id = $request->validate(['id' => ['required', 'uuid']])['id'];

        return $this->attempt(fn () => $images->fetch($id));
    }

    private function attempt(callable $work): JsonResponse
    {
        try {
            return response()->json($work());
        } catch (DraftFailed $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }
    }
}
