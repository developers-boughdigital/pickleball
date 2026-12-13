<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

// Everything staff and visitors see should read as real content. This changes what the
// starter content left behind:
// - calendar plans noted "Demo" (the editorial calendar shows the note);
// - starter article pictures, moved from /uploads/articles/demo/demo-N.webp to /uploads/articles/starter/court-N.webp;
// - "demo paddles" in the starter guide and club notes, which now say "spare paddles to try";
// - the design paddles' draft note "Example from the design", now "Copied from the design";
// - the starter article "Pickleball scoring explained, with a worked example", now "..., point by point".
return new class extends Migration
{
    private const OLD = 'uploads/articles/demo';

    private const NEW = 'uploads/articles/starter';

    private const OLD_TITLE = 'Pickleball scoring explained, with a worked example';

    private const NEW_TITLE = 'Pickleball scoring explained, point by point';

    public function up(): void
    {
        DB::table('editorial_plans')->where('notes', 'Demo')->update(['notes' => null]);

        $this->movePictures(self::OLD, 'demo-', self::NEW, 'court-');
        $this->retitle(self::OLD_TITLE, self::NEW_TITLE);

        foreach (['paddles' => 'summary', 'paddle_guides' => 'intro'] as $table => $column) {
            if (DB::getSchemaBuilder()->hasColumn($table, $column)) {
                DB::table($table)->where($column, 'like', 'Example from the design.%')
                    ->update([$column => DB::raw("replace({$column}, 'Example from the design.', 'Copied from the design.')")]);
            }
        }

        foreach (['paddle_guides' => ['intro', 'closing'], 'clubs' => ['description', 'membership_notes']] as $table => $columns) {
            foreach ($columns as $column) {
                if (! DB::getSchemaBuilder()->hasColumn($table, $column)) {
                    continue;
                }
                DB::table($table)->where($column, 'like', '%demo paddles%')->orderBy('id')->get(['id', $column])
                    ->each(fn ($row) => DB::table($table)->where('id', $row->id)->update([
                        $column => str_replace(
                            ['a box of demo paddles', '50+ demo paddles', 'demo paddles'],
                            ['a box of spare paddles to try', '50+ paddles to try', 'spare paddles to try'],
                            $row->$column,
                        ),
                    ]));
            }
        }
    }

    public function down(): void
    {
        $this->movePictures(self::NEW, 'court-', self::OLD, 'demo-');
        $this->retitle(self::NEW_TITLE, self::OLD_TITLE);
    }

    /** Only the starter copy (calendar IDs ED-900 and up), so an article someone wrote is never touched. */
    private function retitle(string $from, string $to): void
    {
        $lower = fn (string $title) => lcfirst($title);
        DB::table('articles')->where('calendar_id', 'like', 'ED-9%')->where('title', $from)->orderBy('id')->get()
            ->each(function ($article) use ($from, $to, $lower) {
                $slug = Str::slug($to);
                DB::table('articles')->where('id', $article->id)->update([
                    'title' => $to,
                    'slug' => DB::table('articles')->where('slug', $slug)->where('id', '!=', $article->id)->exists() ? $article->slug : $slug,
                    'excerpt' => str_replace($lower($from), $lower($to), (string) $article->excerpt) ?: null,
                    'key_answer' => str_replace($lower($from), $lower($to), (string) $article->key_answer) ?: null,
                    'featured_image_alt' => $article->featured_image_alt === $from ? $to : $article->featured_image_alt,
                ]);
                DB::table('editorial_plans')->where('topic', $from)->update(['topic' => $to]);
            });
    }

    /** Moves the starter pictures on disk (when they're there) and points the articles at the new names. */
    private function movePictures(string $from, string $fromPrefix, string $to, string $toPrefix): void
    {
        if (File::isDirectory(public_path($from))) {
            File::ensureDirectoryExists(public_path($to));
            foreach (File::files(public_path($from)) as $file) {
                $name = str_starts_with($file->getFilename(), $fromPrefix) ? $toPrefix.substr($file->getFilename(), strlen($fromPrefix)) : $file->getFilename();
                File::move($file->getPathname(), public_path("{$to}/{$name}"));
            }
            File::deleteDirectory(public_path($from));
        }

        DB::table('articles')->where('featured_image', 'like', "{$from}/%")->orderBy('id')->get(['id', 'featured_image'])
            ->each(fn ($article) => DB::table('articles')->where('id', $article->id)->update([
                'featured_image' => $to.'/'.preg_replace('~^'.preg_quote($fromPrefix, '~').'~', $toPrefix, basename($article->featured_image)),
            ]));
    }
};
