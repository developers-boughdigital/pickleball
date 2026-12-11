<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\EditorialPlan;
use App\Models\Role;
use App\Models\User;
use App\Support\Articles\CalendarImport;
use Database\Seeders\RolesAndPermissionsSeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Tests\TestCase;

class ArticleImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    /** The Calendar sheet's real headers. */
    private const HEADERS = CalendarImport::CALENDAR_COLUMNS;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create()->assignRole(Role::SUPER_ADMIN);
    }

    /**
     * Writes a workbook of sheet name => rows, or a .csv of the first sheet.
     *
     * @param  array<string, list<list<mixed>>>  $sheets
     */
    private function file(array $sheets, string $format = 'xlsx'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'import').".{$format}";
        $writer = $format === 'csv' ? new CsvWriter : new XlsxWriter;
        $writer->openToFile($path);

        $first = true;
        foreach ($sheets as $name => $rows) {
            if ($writer instanceof XlsxWriter) {
                $first ? $writer->getCurrentSheet()->setName($name) : $writer->addNewSheetAndMakeItCurrent()->setName($name);
            }
            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues($row));
            }
            $first = false;
            if ($format === 'csv') {
                break;
            }
        }
        $writer->close();

        return new UploadedFile($path, "editorial-calendar.{$format}", null, null, true);
    }

    /** One Calendar row, with the columns that matter filled in and the rest blank. */
    private function row(array $values): array
    {
        return array_map(fn (string $header) => $values[$header] ?? '', self::HEADERS);
    }

    public function test_categories_import_from_the_workbook_and_skip_duplicates(): void
    {
        ArticleCategory::create(['name' => 'Getting Started', 'description' => 'Ours, edited in the studio.']);

        // The whole workbook: the Calendar sheet comes first, so the importer has to find the Categories one.
        $workbook = $this->file([
            'Calendar' => [self::HEADERS],
            'Categories' => [
                ['Category', 'What it covers', 'Pieces', 'AU cluster volume'],
                ['getting started', 'From the sheet', '=COUNTIF(A:A,A2)', ''],
                ['Rules and Scoring', 'Rules, scoring, serving, the kitchen', '=COUNTIF(A:A,A3)', ''],
                ['Courts and Setup', 'Court dimensions in metres', '', ''],
                ['Rules and Scoring', 'Again', '', ''],
                ['Rules & scoring', 'Only the punctuation differs', '', ''],
                ['', '', '', ''],
                ['Total', '', '', ''],
            ],
        ]);

        $this->actingAs($this->admin)->post('/admin/articles/import/categories', ['file' => $workbook])
            ->assertRedirect('/admin/articles/categories')
            ->assertSessionHas('status', 'Categories imported: 2 categories added, 3 duplicates skipped.');

        $this->assertSame(['Getting Started', 'Rules and Scoring', 'Courts and Setup'], ArticleCategory::orderBy('position')->pluck('name')->all());
        $this->assertSame('Ours, edited in the studio.', ArticleCategory::firstWhere('name', 'Getting Started')->description, 'A duplicate is never changed.');
        $this->assertSame('Rules, scoring, serving, the kitchen', ArticleCategory::firstWhere('name', 'Rules and Scoring')->description);

        $this->get('/admin/articles/categories')->assertOk()
            ->assertSee('3 duplicates skipped')
            ->assertSee('Row 2: “getting started” is already a category (“Getting Started”).')
            ->assertSee('Row 5: “Rules and Scoring” is already a category.')
            ->assertSee('Row 6: “Rules &amp; scoring” is already a category (“Rules and Scoring”).', false);

        // A .csv of the sheet works the same way, and a second run adds nothing.
        $csv = $this->file(['Categories' => [['Category', 'What it covers'], ['Courts and Setup', 'x'], ['Travel', 'Pickleball holidays']]], 'csv');
        $this->post('/admin/articles/import/categories', ['file' => $csv])->assertSessionHas('status', 'Categories imported: 1 category added, 1 duplicates skipped.');
        $this->assertSame(4, ArticleCategory::count());
    }

    public function test_calendar_rows_become_draft_articles_with_a_brief_and_a_calendar_date(): void
    {
        $rules = ArticleCategory::create(['name' => 'Rules and Scoring']);
        $clubs = ArticleCategory::create(['name' => 'Clubs and Organisers']);
        Article::create(['title' => 'An older piece', 'calendar_id' => 'ED-003', 'author_id' => $this->admin->id]);
        Article::create(['title' => 'Pickleball net height in cm', 'author_id' => $this->admin->id])->delete();

        $workbook = $this->file(['Calendar' => [
            self::HEADERS,
            $this->row(['ID' => 'ED-001', 'Title' => 'Pickleball rules: the complete guide for Australian players', 'Category' => 'Rules and Scoring',
                'Draft due' => new DateTimeImmutable('2026-11-23'), 'Primary keyword (AU)' => 'pickleball rules', 'Format' => 'Pillar guide', 'Level' => 'New',
                'Own-data hook' => 'Poll of clubs on the most-disputed rules', 'Visuals required' => 'Court diagram', 'Expert or reviewer' => 'Referee or coach',
                'Words' => '2500–3500', 'Secondary keywords (AU)' => 'rules of pickleball; pickleball rules australia', 'US keywords to cover' => 'pickleball rules for dummies (90)',
                'Proposed URL' => '/learn/rules-scoring/pickleball-rules/', 'Notes' => 'Lead with the two-bounce rule.']),
            $this->row(['ID' => 'ED-002', 'Title' => 'How to start a pickleball club', 'Category' => 'clubs and organisers', 'Level' => 'Club/organiser', 'Words' => '300–500',
                'Draft due' => new DateTimeImmutable('2026-12-07')]),
            // Duplicates: an ID already in the studio, a title in the bin, a title earlier in this file.
            $this->row(['ID' => 'ED-003', 'Title' => 'What is pickleball?', 'Category' => 'Rules and Scoring']),
            $this->row(['ID' => 'ED-004', 'Title' => 'Pickleball net height in CM', 'Category' => 'Rules and Scoring']),
            $this->row(['ID' => 'ED-005', 'Title' => 'How to start a pickleball club', 'Category' => 'Clubs and Organisers']),
            // Only the punctuation differs, and the same address as ED-001 under another title.
            $this->row(['ID' => 'ED-007', 'Title' => 'How to Start a Pickleball Club!', 'Category' => 'Clubs and Organisers']),
            $this->row(['ID' => 'ED-008', 'Title' => 'The pickleball rules, explained', 'Category' => 'Rules and Scoring', 'Proposed URL' => '/learn/rules/pickleball-rules/']),
            // Problems.
            $this->row(['ID' => 'ED-006', 'Title' => 'Paddle reviews', 'Category' => 'Gear and Equipment']),
            $this->row(['ID' => 'Row seven', 'Title' => 'A bad ID', 'Category' => 'Rules and Scoring']),
            $this->row(['ID' => '', 'Title' => '', 'Category' => '']),
        ]]);

        $this->actingAs($this->admin)->post('/admin/articles/import/calendar', ['file' => $workbook])
            ->assertRedirect('/admin/articles/calendar')
            ->assertSessionHas('status', 'Calendar articles imported: 2 draft articles added, 2 put on the calendar, 5 duplicates skipped, 2 with problems.');

        $rulesGuide = Article::firstWhere('calendar_id', 'ED-001');
        $this->assertSame('draft', $rulesGuide->status);
        $this->assertSame('pickleball-rules', $rulesGuide->slug);
        $this->assertTrue($rulesGuide->category->is($rules));
        $this->assertSame('new', $rulesGuide->level);
        $this->assertSame('Pillar guide', $rulesGuide->format);
        $this->assertSame('pickleball rules', $rulesGuide->primary_keyword);
        $this->assertSame('rules of pickleball; pickleball rules australia', $rulesGuide->secondary_keywords);
        $this->assertSame($this->admin->id, $rulesGuide->author_id);
        $this->assertSame('long', $rulesGuide->brief['length']);
        $this->assertSame('pickleball rules', $rulesGuide->brief['primary_keyword']);
        foreach (['Our own data to use: Poll of clubs', 'Visuals needed: Court diagram', 'Checked by: Referee or coach.', 'Also cover these US searches: pickleball rules for dummies (90)', 'Notes: Lead with the two-bounce rule.'] as $line) {
            $this->assertStringContainsString($line, $rulesGuide->brief['instructions']);
        }

        // An audience rather than a level goes into the brief; categories match whatever the case.
        $club = Article::firstWhere('calendar_id', 'ED-002');
        $this->assertNull($club->level);
        $this->assertTrue($club->category->is($clubs));
        $this->assertStringContainsString('Written for: Club/organiser.', $club->brief['instructions']);
        $this->assertStringContainsString('Length: 300–500 words.', $club->brief['instructions']);
        $this->assertSame('news', $club->brief['length']);

        // On the calendar at the draft due date, linked to its article.
        $plan = EditorialPlan::firstWhere('article_id', $rulesGuide->id);
        $this->assertSame('2026-11-23', $plan->planned_for->format('Y-m-d'));
        $this->assertSame('Lead with the two-bounce rule.', $plan->notes);

        $this->assertSame(4, Article::withTrashed()->count(), 'Only the two new rows were added to the two already there.');

        $this->get('/admin/articles/calendar?month=2026-11')->assertOk()
            ->assertSee('Pickleball rules: the complete guide for Australian players')
            ->assertSee('Row 4: ED-003 (What is pickleball?) is already in the studio as “An older piece”.')
            ->assertSee('Row 5: ED-004 (Pickleball net height in CM) is already in the studio (in the bin) as “Pickleball net height in cm”.')
            ->assertSee('Row 6: ED-005 (How to start a pickleball club) appears earlier in this file.')
            ->assertSee('Row 7: ED-007 (How to Start a Pickleball Club!) appears earlier in this file as “How to start a pickleball club”.')
            ->assertSee('Row 8: ED-008 (The pickleball rules, explained) appears earlier in this file as “Pickleball rules: the complete guide for Australian players”.')
            ->assertSee('There’s no category called “Gear and Equipment”', false)
            ->assertSee('The ID should look like ED-001.');

        // Running it again adds nothing.
        $this->post('/admin/articles/import/calendar', ['file' => $workbook])->assertSessionHas('status', fn (string $status) => str_starts_with($status, 'Calendar articles imported: 0 draft articles added'));
        $this->assertSame(4, Article::withTrashed()->count());
    }

    public function test_a_calendar_csv_reads_australian_dates_and_bad_files_are_turned_away(): void
    {
        ArticleCategory::create(['name' => 'Technique']);

        $csv = $this->file(['Calendar' => [
            self::HEADERS,
            $this->row(['ID' => 'ED-040', 'Title' => 'How to hit a third shot drop', 'Category' => 'Technique', 'Draft due' => '7/12/2026', 'Words' => '1500']),
            $this->row(['ID' => 'ED-041', 'Title' => 'The Erne explained', 'Category' => 'Technique', 'Draft due' => 'next Tuesday']),
        ]], 'csv');

        $this->actingAs($this->admin)->post('/admin/articles/import/calendar', ['file' => $csv])
            ->assertSessionHas('status', 'Calendar articles imported: 1 draft article added, 1 put on the calendar, 1 with problems.');
        $this->assertSame('2026-12-07', EditorialPlan::sole()->planned_for->format('Y-m-d'));
        $this->assertSame('standard', Article::firstWhere('calendar_id', 'ED-040')->brief['length']);

        // The wrong sheet, and a file that isn't a spreadsheet.
        $this->post('/admin/articles/import/calendar', ['file' => $this->file(['Categories' => [['Category', 'What it covers']]], 'csv')])
            ->assertSessionHasErrors(['file' => 'The first row needs the column headers, including “Title”. Check you picked the right sheet or file.'], null, 'import');
        $this->post('/admin/articles/import/calendar', ['file' => UploadedFile::fake()->create('calendar.pdf', 10)])
            ->assertSessionHasErrors(['file' => 'Upload an .xlsx or .csv file.'], null, 'import');

        // Blank templates with the workbook's headers.
        $this->get('/admin/articles/import/calendar/template?format=csv')->assertOk()->assertDownload('calendar-template.csv');
        $this->get('/admin/articles/import/categories/template')->assertOk()->assertDownload('categories-template.xlsx');
    }

    public function test_only_people_who_can_write_articles_can_import(): void
    {
        $viewer = User::factory()->create()->assignRole('Viewer');
        $file = $this->file(['Categories' => [['Category', 'What it covers'], ['Travel', '']]], 'csv');

        $this->actingAs($viewer)->post('/admin/articles/import/categories', ['file' => $file])->assertForbidden();
        $this->post('/admin/articles/import/calendar', ['file' => $file])->assertForbidden();
        $this->get('/admin/articles/categories')->assertOk()->assertDontSee('Import from a spreadsheet');
        $this->assertSame(0, ArticleCategory::count());
    }
}
