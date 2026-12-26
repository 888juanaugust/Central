<?php

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Every English string the UI shows passes through __(), so a lang/<locale>.json
 * translates it without a code change. Run `node tools/i18n/wrap-literals.mjs`
 * to wrap what this test lists; the two apply the same rules.
 */
class TranslationGuardTest extends TestCase
{
    private const METHODS = ['label', 'placeholder', 'helperText', 'hint', 'title', 'heading', 'description', 'modalHeading', 'modalDescription', 'modalSubmitActionLabel', 'modalCancelActionLabel', 'emptyStateHeading', 'emptyStateDescription', 'body', 'tooltip', 'successNotificationTitle', 'navigationLabel', 'addActionLabel', 'trueLabel', 'falseLabel'];

    private const MAKES = ['Tab', 'Section', 'Fieldset', 'Stat', 'TableColumn', 'Step'];

    /** Methods whose body is text for the screen; a pattern (\w+Label) names a family of them. */
    private const LABEL_METHODS = ['label', 'help', 'options', 'description', 'title', 'heading', 'statuses', 'getSubheading', 'getHeading', 'getTitle', '\\w+Label'];

    /** Where a person looks: the panel, Central's screens and the buyer portal. */
    private const SCREENS = '#^(?:Filament|Client/Filament|Client/Portal)/#';

    /** Fields, columns, entries and filters: each names itself, in the screen's language. */
    private const COMPONENTS = [
        'TextInput', 'Select', 'Textarea', 'DatePicker', 'DateTimePicker', 'TimePicker', 'Toggle', 'Checkbox', 'CheckboxList', 'Radio', 'FileUpload', 'RichEditor',
        'MarkdownEditor', 'KeyValue', 'TagsInput', 'ColorPicker', 'ToggleButtons', 'Repeater', 'Placeholder', 'MoneyInput',
        'TextColumn', 'IconColumn', 'ImageColumn', 'ToggleColumn', 'SelectColumn', 'TextInputColumn', 'CheckboxColumn', 'Tanggal', 'Rupiah',
        'TextEntry', 'IconEntry', 'ImageEntry', 'Filter', 'SelectFilter', 'TernaryFilter',
    ];

    /** Column helpers whose second argument is the label: static::money('total', 'Total'). */
    private const LABEL_HELPERS = '(?:static|self|PricedDocumentForm|SettlementLineFields)::(?:money|text|date|quantity|amount)';

    private const SQ = "'(?:[^'\\\\]|\\\\.)*'";

    private const DQ = '"(?:[^"\\\\]|\\\\.)*"';

    public function test_no_inline_ui_string_escapes_the_translator(): void
    {
        $offences = [];
        foreach ((new Finder)->files()->in(dirname(__DIR__, 2).'/app')->name('*.php') as $file) {
            $src = $file->getContents();
            $rel = $file->getRelativePathname();
            $methods = implode('|', self::METHODS);
            foreach ($this->findAll($src, "/->(?:{$methods})\\(\\s*(".self::SQ.')\\s*\\)/') as [$lit, $line]) {
                if (self::isText(self::inner($lit))) {
                    $offences[] = "{$rel}:{$line} {$lit}";
                }
            }
            foreach ($this->findAll($src, "/->(?:{$methods})\\(\\s*(\"(?:[^\"\\\\]|\\\\.)*\")\\s*\\)/") as [$lit, $line]) {
                if (self::isText(self::inner($lit))) {
                    $offences[] = "{$rel}:{$line} {$lit}";
                }
            }
            // ->modalHeading(fn (Order $record) => "Order {$record->number}"): the same methods, their text made by a closure.
            foreach ($this->findAll($src, "/->(?:{$methods})\\(\\s*(?:static\\s+)?fn\\s*\\([^()]*\\)(?:\\s*:\\s*\\??\\w+)?\\s*=>\\s*(".self::SQ.'|'.self::DQ.')\\s*\\)/') as [$lit, $line]) {
                if (self::isLabelish(self::written($lit))) {
                    $offences[] = "{$rel}:{$line} {$lit}";
                }
            }
            // ->modalDescription(fn ($record) => 'Giro '.$record->number.' for …'): a sentence joined from pieces never reaches the translator.
            foreach ($this->findAll($src, "/->(?:{$methods})\\(\\s*(?:static\\s+)?fn\\s*\\([^()]*\\)(?:\\s*:\\s*\\??\\w+)?\\s*=>\\s*(".self::SQ.'|'.self::DQ.')\\s*\\./') as [$lit, $line]) {
                if (self::isLabelish(self::written($lit))) {
                    $offences[] = "{$rel}:{$line} {$lit}. … (joined from pieces: one __() with :placeholders, by hand)";
                }
            }
            $makes = implode('|', self::MAKES);
            foreach ($this->findAll($src, "/(?:{$makes})::make\\(\\s*(".self::SQ.')/') as [$lit, $line]) {
                if (self::isLabelish(self::inner($lit))) {
                    $offences[] = "{$rel}:{$line} {$lit}";
                }
            }
            // Messages the user reads: exceptions shown in notifications, validation failures.
            foreach (['new\\s+\\\\?RuntimeException\\(\\s*', '\\$fail\\(\\s*'] as $opener) {
                foreach ($this->findAll($src, "/{$opener}(".self::SQ.'|"(?:[^"\\\\]|\\\\.)*")/') as [$lit, $line]) {
                    if (self::isText(self::inner($lit))) {
                        $offences[] = "{$rel}:{$line} {$lit}";
                    }
                }
            }
            foreach ($this->findAll($src, '/'.self::LABEL_HELPERS.'\\(\\s*'.self::SQ.'\\s*,\\s*('.self::SQ.')/') as [$lit, $line]) {
                if (self::isText(self::inner($lit))) {
                    $offences[] = "{$rel}:{$line} {$lit}";
                }
            }
            foreach ($this->blocks($src, '/\\bfunction\\s+exportHeaders\\s*\\(/', '(', ')', true) as [$block, $offset]) {
                foreach ($this->findAll($block, '/[\\[,]\\s*('.self::SQ.')(?=\\s*[,\\]])/') as [$lit, $line, $pos]) {
                    if (self::isText(self::inner($lit))) {
                        $offences[] = "{$rel}:".(substr_count(substr($src, 0, $offset + $pos), "\n") + 1)." {$lit}";
                    }
                }
            }
            // A stored code is shown through Format::code() (lang/<locale>/status.php), never made readable by hand.
            if ($rel !== 'Domain/Shared/Format.php') {
                foreach ($this->findAll($src, '/\\b(ucfirst)\\(/') as [$lit, $line]) {
                    $offences[] = "{$rel}:{$line} ucfirst(): use Format::code()";
                }
            }
            // abort(403, 'An approved count cannot be changed.'): the error page shows the message.
            foreach ($this->findAll($src, '/\\babort(?:_if|_unless)?\\((?:[^;()]|\\([^()]*\\))*?,\\s*('.self::SQ.'|'.self::DQ.')\\s*\\)/') as [$lit, $line]) {
                if (self::isText(self::written($lit))) {
                    $offences[] = "{$rel}:{$line} {$lit}";
                }
            }
            $screen = preg_match(self::SCREENS, $rel) === 1;
            // $row->name ?? '(no salesperson)': the word a report or a screen falls back on.
            if ($screen || str_contains($rel, 'Reports/')) {
                foreach ($this->findAll($src, '/\\?\\?\\s*('.self::SQ.')/') as [$lit, $line]) {
                    if (self::isSaid(self::inner($lit))) {
                        $offences[] = "{$rel}:{$line} {$lit}";
                    }
                }
            }
            // ExcelExport::download('VAT Return', …, ['Tax', 'Date', …], …): a sheet's title and headings.
            foreach ($this->blocks($src, '/\\bExcelExport::download\\(/', '(', ')') as [$block, $offset]) {
                foreach ($this->findAll($block, '/(?:(?<!__)\\(|[\\[,])\\s*('.self::SQ.')(?=\\s*[,\\])])/') as [$lit, $line, $pos]) {
                    if (self::isLabelish(self::inner($lit))) {
                        $offences[] = "{$rel}:".(substr_count(substr($src, 0, $offset + $pos), "\n") + 1)." {$lit}";
                    }
                }
            }
            // self::row('unassigned', 'No location', …): a phrase handed to a helper on a screen is shown as it is.
            if ($screen) {
                foreach ($this->findAll($src, '/(?:(?<!__)(?<![fF]ont)\\(|,)\\s*(\'\\(?[A-Z][a-z]+(?: [A-Za-z]+)+\\)?\')\\s*(?=[,)])/') as [$lit, $line]) {
                    $offences[] = "{$rel}:{$line} {$lit}";
                }
            }
            $blocks = [];
            if ($screen) {
                $blocks = array_merge(
                    $blocks,
                    $this->blocks($src, '/->options\\(\\s*\\[/', '[', ']'),
                    $this->blocks($src, '/->validationMessages\\(\\s*\\[/', '[', ']'),
                    $this->blocks($src, '/\\bmatch\\s*\\(/', '(', ')', true),
                );
            }
            $labelMethods = implode('|', self::LABEL_METHODS);
            $labelBlocks = $this->blocks($src, "/\\bfunction\\s+(?:{$labelMethods})\\s*\\(/", '(', ')', true);
            $blocks = array_merge($blocks, $labelBlocks);
            // $state === 'processed' ? 'Collected' : 'Pending': the two words of a ternary are text like any other.
            foreach ($screen ? [[$src, 0]] : $labelBlocks as [$block, $offset]) {
                foreach ($this->findAll($block, '/(?|\\?\\s*('.self::SQ.')\\s*:(?!:)|\\?[^?:;\\n]*?[^:]:\\s*('.self::SQ.'))/') as [$lit, $line, $pos]) {
                    if (self::isSaid(self::inner($lit))) {
                        $offences[] = "{$rel}:".(substr_count(substr($src, 0, $offset + $pos), "\n") + 1)." {$lit}";
                    }
                }
            }
            foreach ($blocks as [$block, $offset]) {
                // Double-quoted text counts too: an apostrophe in the sentence is what makes one.
                foreach ($this->findAll($block, '/(?|(?:=>\\s*|\\breturn\\s+)('.self::SQ.')|\\breturn\\s+('.self::DQ.')\\s*;|=>\\s*('.self::DQ.')(?=\\s*[,\\])}]))/') as [$lit, $line, $pos]) {
                    if (self::isLabelish(self::written($lit))) {
                        $offences[] = "{$rel}:".(substr_count(substr($src, 0, $offset + $pos), "\n") + 1)." {$lit}";
                    }
                }
            }
        }
        foreach ((new Finder)->files()->in(dirname(__DIR__, 2).'/resources/views')->name('*.blade.php') as $file) {
            $rel = 'resources/views/'.$file->getRelativePathname();
            foreach ($this->findAll($file->getContents(), '/>[ \\t]*\\n?[ \\t]*([A-Z][^<>{}@\\n]*?)[ \\t]*\\n?[ \\t]*</') as [$text, $line]) {
                if (self::isText(trim($text))) {
                    $offences[] = "{$rel}:{$line} >{$text}<";
                }
            }
            foreach (['placeholder', 'heading', 'description'] as $attribute) {
                foreach ($this->findAll($file->getContents(), '/\\s'.$attribute.'="([A-Z][^"{}@]*)"/') as [$text, $line]) {
                    $offences[] = "{$rel}:{$line} {$attribute}=\"{$text}\"";
                }
            }
        }

        $this->assertSame([], $offences, "Inline UI strings not wrapped in __(); run node tools/i18n/wrap-literals.mjs (it leaves a double-quoted literal with a backslash, and a sentence joined from pieces, alone: wrap those by hand):\n".implode("\n", $offences));
    }

    public function test_every_field_column_entry_and_filter_carries_its_own_label(): void
    {
        $components = implode('|', self::COMPONENTS);
        $offences = [];
        foreach ((new Finder)->files()->in(dirname(__DIR__, 2).'/app')->name('*.php') as $file) {
            $src = $file->getContents();
            // TextInput::make('ratio') in a repeater's table row: its label is hidden, and still what a screen reader
            // says and what a validation message names. Filament makes one from the name, never translated.
            foreach ($this->findAll($src, "/\\b((?:{$components})::(?:make|inCurrency))\\(\\s*'[^']+'/") as [$make, $line, $pos]) {
                $open = (int) strpos($src, '(', $pos);
                if (! in_array('label', $this->chained($src, $this->matchBracket($src, $open, '(', ')') + 1), true)) {
                    $offences[] = $file->getRelativePathname().":{$line} ".substr($src, $pos, (int) strpos($src, "'", $open + 2 + (int) strspn($src, " \n", $open + 1)) - $pos + 1).')';
                }
            }
        }

        $this->assertSame([], $offences, "Without ->label(__('…')) of their own:\n".implode("\n", $offences));
    }

    public function test_a_tab_group_is_named_in_the_screens_language(): void
    {
        $offences = [];
        foreach ((new Finder)->files()->in(dirname(__DIR__, 2).'/app')->name('*.php') as $file) {
            // Tabs::make('customer'): the group's name is its aria-label, read out as it is.
            foreach ($this->findAll($file->getContents(), '/\\b(Tabs::make\\(\\s*(?:'.self::SQ.'|'.self::DQ.'))/') as [$make, $line]) {
                $offences[] = $file->getRelativePathname().":{$line} {$make})";
            }
        }

        $this->assertSame([], $offences, "Tab groups named by a bare word (a resource's is static::getModelLabel(), a page's its translated title):\n".implode("\n", $offences));
    }

    public function test_a_table_outside_a_resource_names_its_rows(): void
    {
        $offences = [];
        foreach ((new Finder)->files()->in(dirname(__DIR__, 2).'/app')->name('*.php')->notPath('Resources') as $file) {
            $src = $file->getContents();
            // A resource hands its table the resource's label; a table on a page, a widget or a Livewire component
            // takes its rows' name from the model's class ("stock opname result") unless it is given one.
            foreach ($this->blocks($src, '/\\bfunction\\s+table\\s*\\(/', '(', ')', true) as [$block, $offset]) {
                if (str_contains($block, '->query(') && ! str_contains($block, '->modelLabel(')) {
                    $offences[] = $file->getRelativePathname().':'.(substr_count(substr($src, 0, $offset), "\n") + 1);
                }
            }
        }

        $this->assertSame([], $offences, "Tables without ->modelLabel(__('…')):\n".implode("\n", $offences));
    }

    private static function inner(string $lit): string
    {
        return substr($lit, 1, -1);
    }

    /** What the literal itself says: the text between a double-quoted one's interpolations ("{$from}-{$to}" says nothing). */
    private static function written(string $lit): string
    {
        return $lit[0] === '"' ? trim((string) preg_replace('/\{\$[^}]*\}|\$\w+(?:->\w+)*/', '', self::inner($lit))) : self::inner($lit);
    }

    private static function isText(string $s): bool
    {
        return preg_match('/[A-Za-z]/', $s) === 1 && ! str_starts_with($s, 'heroicon') && ! str_starts_with($s, 'App\\') && preg_match('/^[a-z-]+:\s*$/', $s) !== 1;
    }

    private static function isLabelish(string $s): bool
    {
        return self::isText($s) && preg_match('/[A-Z ]/', $s) === 1;
    }

    /** A word or a phrase said to a person: it starts a sentence or stands in brackets ("Collected", "(no salesperson)"). */
    private static function isSaid(string $s): bool
    {
        return self::isLabelish($s) && preg_match('/^(?:[A-Z][a-z]|\\([A-Za-z])/', $s) === 1 && preg_match('#[/\\\\:,]#', $s) !== 1;
    }

    /** @return list<string> the methods called on the expression that ends before $from: ->required()->native(false) */
    private function chained(string $src, int $from): array
    {
        $methods = [];
        $n = strlen($src);
        for ($i = $from; $i < $n;) {
            $i += strspn($src, " \t\r\n", $i);
            if (substr($src, $i, 2) === '//') {
                $i = strpos($src, "\n", $i) ?: $n;

                continue;
            }
            if (preg_match('/\\G\\??->(\\w+)\\(/', $src, $m, 0, $i) !== 1) {
                break;
            }
            $methods[] = $m[1];
            $close = $this->matchBracket($src, $i + strlen($m[0]) - 1, '(', ')');
            if ($close < 0) {
                break;
            }
            $i = $close + 1;
        }

        return $methods;
    }

    /** @return list<array{0: string, 1: int, 2: int}> capture, line, offset of each match */
    private function findAll(string $src, string $pattern): array
    {
        preg_match_all($pattern, $src, $all, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
        $out = [];
        foreach ($all as $m) {
            $out[] = [$m[1][0], substr_count(substr($src, 0, $m[1][1]), "\n") + 1, $m[1][1]];
        }

        return $out;
    }

    /** @return list<array{0: string, 1: int}> each bracketed block after an opener, with its offset */
    private function blocks(string $src, string $opener, string $open, string $close, bool $thenBraces = false): array
    {
        preg_match_all($opener, $src, $all, PREG_OFFSET_CAPTURE);
        $blocks = [];
        foreach ($all[0] as [$text, $offset]) {
            $start = strpos($src, $open, $offset + strlen($text) - 1);
            if ($start === false) {
                continue;
            }
            $end = $this->matchBracket($src, $start, $open, $close);
            if ($end < 0) {
                continue;
            }
            if ($thenBraces) {
                $brace = strpos($src, '{', $end);
                if ($brace === false) {
                    continue;
                }
                $between = trim(substr($src, $end + 1, $brace - $end - 1));
                if ($between !== '' && preg_match('/^:\s*\??[\w\\\\|]+$/', $between) !== 1) {
                    continue;
                }
                $start = $brace;
                $end = $this->matchBracket($src, $brace, '{', '}');
                if ($end < 0) {
                    continue;
                }
            }
            $blocks[] = [substr($src, $start, $end - $start + 1), $start];
        }

        return $blocks;
    }

    private function matchBracket(string $src, int $start, string $open, string $close): int
    {
        $depth = 0;
        $quote = null;
        for ($i = $start, $n = strlen($src); $i < $n; $i++) {
            $c = $src[$i];
            if ($quote !== null) {
                if ($c === '\\') {
                    $i++;
                } elseif ($c === $quote) {
                    $quote = null;
                }

                continue;
            }
            if ($c === "'" || $c === '"') {
                $quote = $c;
            } elseif ($c === '/' && ($src[$i + 1] ?? '') === '/') {
                $i = strpos($src, "\n", $i) ?: $n;
            } elseif ($c === $open) {
                $depth++;
            } elseif ($c === $close && --$depth === 0) {
                return $i;
            }
        }

        return -1;
    }
}
