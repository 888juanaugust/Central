<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Domain\Approval\ApprovalEngine;
use App\Domain\Approval\ApprovalType;
use App\Models\Approval\ApprovalRequest;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Adds a listener to a document type the approval engine already knows, after what the type itself does. */
final class PointsDecisions
{
    /**
     * @param  class-string<Model>  $model
     * @param  Closure(Model, ?ApprovalRequest): void  $told  told whenever a request of the type opens or is decided
     */
    public static function listen(ApprovalEngine $approvals, string $model, Closure $told): void
    {
        $type = $approvals->typeOf($model) ?? throw new LogicException("{$model} is not registered with the approval engine.");
        $approvals->register(new ApprovalType(
            model: $type->model,
            transactionType: $type->transactionType,
            enabled: $type->enabled,
            requiredWithoutRule: $type->requiredWithoutRule,
            beforeApprove: $type->beforeApprove,
            changed: function (Model $document, ?ApprovalRequest $request, ?User $actor) use ($type, $told): void {
                if ($type->changed !== null) {
                    ($type->changed)($document, $request, $actor);
                }
                $told($document, $request);
            },
            settledBefore: $type->settledBefore,
            requiredFor: $type->requiredFor,
        ));
    }
}
