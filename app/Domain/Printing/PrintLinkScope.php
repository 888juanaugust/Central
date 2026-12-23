<?php

declare(strict_types=1);

namespace App\Domain\Printing;

use Illuminate\Http\Request;

/**
 * What a print link carries beside the document. The base carries nothing;
 * a layer that keeps several sets of books (Central's companies) signs in
 * the books the link was made in and refuses it in any other, so a print tab
 * reopened after a switch never prints another company's document of the
 * same number.
 */
class PrintLinkScope
{
    /** @return array<string, scalar> */
    public function parameters(): array
    {
        return [];
    }

    /** A reason to refuse the link in the books open now, or null to print. */
    public function refusal(Request $request): ?string
    {
        return null;
    }
}
