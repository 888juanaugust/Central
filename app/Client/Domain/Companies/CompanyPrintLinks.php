<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use App\Domain\Printing\PrintLinkScope;
use Illuminate\Http\Request;

/** A print link names the company it was made in, and prints only while that company is open. */
final class CompanyPrintLinks extends PrintLinkScope
{
    public const PARAMETER = 'company';

    public function __construct(private readonly CompanyContext $context) {}

    public function parameters(): array
    {
        $company = $this->context->current();

        return $company === null ? [] : [self::PARAMETER => $company->slug];
    }

    public function refusal(Request $request): ?string
    {
        $made = $request->query(self::PARAMETER);
        $open = $this->context->current();
        if (! is_string($made) || $open === null || $made === $open->slug) {
            return null;
        }
        $name = Company::bySlug($made)?->name ?? $made;

        return __('This print belongs to :company. Switch to it, then print again.', ['company' => $name]);
    }
}
