<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use Illuminate\Contracts\Queue\Job;

/**
 * A queued job runs in the company that queued it: the payload carries the
 * company's id, and the worker opens it for the job and reopens what was open
 * before once it ends (a sync job runs inside the request that queued it).
 */
final class QueueCompany
{
    public const PAYLOAD_KEY = 'centralCompany';

    /** @var array<string, ?Company> what was open before each running job, by the job */
    private array $before = [];

    public function __construct(private readonly CompanyContext $context) {}

    /** @return array<string, ?int> */
    public function payload(): array
    {
        return [self::PAYLOAD_KEY => $this->context->current()?->id];
    }

    public function starting(Job $job): void
    {
        $this->before[$this->key($job)] = $this->context->current();
        $id = $job->payload()[self::PAYLOAD_KEY] ?? null;
        // A job queued before there were several companies works in the home company.
        $company = $id === null ? ($this->context->current() ?? Company::query()->where('is_home', true)->first()) : Company::query()->find($id);
        if ($company !== null && ! $company->is($this->context->current())) {
            $this->context->open($company);
        }
    }

    public function ended(Job $job): void
    {
        $key = $this->key($job);
        if (! array_key_exists($key, $this->before)) {
            return;
        }
        $before = $this->before[$key];
        unset($this->before[$key]);
        if ($before === null) {
            $this->context->close();
        } elseif (! $before->is($this->context->current())) {
            $this->context->open($before);
        }
    }

    private function key(Job $job): string
    {
        return (string) ($job->uuid() ?? spl_object_id($job));
    }
}
