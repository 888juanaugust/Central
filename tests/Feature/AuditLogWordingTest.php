<?php

namespace Tests\Feature;

use App\Client\Models\AuthorizationRequest;
use App\Domain\Access\MenuRegistry;
use App\Domain\Audit\AuditDetails;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Lang;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** Every code, record type and detail name the activity log stores reads as words, in English and in Indonesian. */
class AuditLogWordingTest extends TestCase
{
    /** Detail names that are the same word in both languages. */
    private const SAME = ['Domain', 'Email', 'Status', 'Total'];

    /** The calls that write a row: the Auditor itself, and the helpers that pass their code on to it. */
    private const WRITERS = [
        '/\bAuditor::log\(/' => null,
        '/->record\(/' => 'RecordsAuthEvents.php',
        '/\$this->log\(/' => 'Reconciler.php',
        '/->logOnParent\(/' => 'RecordsChildActivity.php',
    ];

    /** Names a writer adds to the details outside the call itself, by the writer that builds them. */
    private const META_BUILT_APART = [
        'ip', // RecordsAuthEvents::record()
        'book_balance', 'cleared_balance', 'uncleared', 'difference', // Reconciler::summary()
        'sales_user_id', 'marketing_user_id', // TeamAssigner::assign()
        'price_category_id', 'payment_term_id', 'credit_limit_age_enabled', 'credit_limit_age_days', // CustomerType::terms()
        'groups', 'branches', // User::memberships()
        'rights', 'special', // ReshapeGroupsCommand::handle()
    ];

    /** @return list<list<string>> the arguments of every call that writes the log */
    private function calls(): array
    {
        $calls = [];
        foreach ((new Finder)->files()->in(dirname(__DIR__, 2).'/app')->name('*.php') as $file) {
            foreach (self::WRITERS as $pattern => $only) {
                if ($only !== null && $file->getFilename() !== $only) {
                    continue;
                }
                $src = $file->getContents();
                preg_match_all($pattern, $src, $found, PREG_OFFSET_CAPTURE);
                foreach ($found[0] as [$text, $offset]) {
                    $calls[] = $this->arguments($src, $offset + strlen($text));
                }
            }
        }

        return $calls;
    }

    /** @return list<string> the source of each argument, from just after the opening parenthesis */
    private function arguments(string $src, int $from): array
    {
        $arguments = [''];
        $depth = 0;
        foreach (array_slice(token_get_all('<?php '.substr($src, $from)), 1) as $token) {
            $text = is_array($token) ? $token[1] : $token;
            if ($depth === 0 && $text === ')') {
                break;
            }
            if ($depth === 0 && $text === ',') {
                $arguments[] = '';

                continue;
            }
            $depth += match ($text) {
                '(', '[', '{', '${' => 1,
                ')', ']', '}' => -1,
                default => 0,
            };
            $arguments[array_key_last($arguments)] .= $text;
        }

        return $arguments;
    }

    /** @return list<string> */
    private function codes(): array
    {
        $codes = [];
        foreach ($this->calls() as $arguments) {
            // A quoted code, or the two of a choice; a prefix ending in "_" is completed below.
            preg_match_all("/'([a-z0-9_]*[a-z0-9])'/", $arguments[0], $found);
            $codes = [...$codes, ...$found[1]];
        }
        foreach ([AuthorizationRequest::APPROVED, AuthorizationRequest::REJECTED, AuthorizationRequest::STALE] as $status) {
            $codes[] = 'authorization_'.$status;
        }

        return array_values(array_unique($codes));
    }

    /** @return list<string> */
    private function metaKeys(): array
    {
        $keys = self::META_BUILT_APART;
        foreach ($this->calls() as $arguments) {
            preg_match_all("/'(\w+)'\s*=>/", implode(',', array_slice($arguments, 1)), $found);
            $keys = [...$keys, ...$found[1]];
        }

        return array_values(array_unique($keys));
    }

    public function test_every_action_code_has_its_words_in_both_languages(): void
    {
        $codes = $this->codes();
        $this->assertContains('login_succeeded', $codes, 'the helpers\' codes are read too');
        $this->assertContains('approval_given', $codes, 'and both codes of a choice');

        $missing = [];
        foreach (['en', 'id'] as $locale) {
            foreach ($codes as $code) {
                if (! Lang::hasForLocale("status.audit.{$code}", $locale)) {
                    $missing[] = "{$locale}: {$code}";
                }
            }
        }

        $this->assertSame([], $missing, 'Codes without an entry in status.audit:');
    }

    public function test_every_record_type_without_a_screen_has_its_words_in_both_languages(): void
    {
        $missing = [];
        foreach (Relation::morphMap() as $alias => $model) {
            foreach (['en', 'id'] as $locale) {
                if (app(MenuRegistry::class)->menuKeyForModel($model) === null && ! Lang::hasForLocale("status.record.{$alias}", $locale)) {
                    $missing[] = "{$locale}: {$alias}";
                }
            }
        }

        $this->assertSame([], $missing, 'Record types without an entry in status.record:');
    }

    public function test_every_detail_name_the_writers_use_reads_in_indonesian(): void
    {
        $keys = $this->metaKeys();
        $this->assertContains('guard', $keys, 'the helpers\' names are read too');

        $english = [];
        foreach ($keys as $key) {
            app()->setLocale('en');
            $en = AuditDetails::label($key);
            app()->setLocale('id');
            $id = AuditDetails::label($key);
            if ($id === $en && ! in_array($id, self::SAME, true)) {
                $english[] = $key;
            }
        }

        $this->assertSame([], $english, 'Detail names without Indonesian:');
    }
}
