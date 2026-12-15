<?php

namespace App\Modules\Webhooks\Http;

use App\Modules\Webhooks\WebhookStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Accept synthetic payment fields only. The server supplies the source and reference.
 */
final class CreateWebhookRequest extends FormRequest
{
    /**
     * Reserve four characters for the payment reference prefix.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'event_id' => ['required', 'string', 'max:76', 'regex:/\Ademo_[a-z0-9_-]+\z/'],
            'amount_cents' => ['required', 'integer:strict', 'min:1', 'max:100000000'],
            'currency' => ['required', 'in:USD,EUR,GBP'],
            'status' => ['sometimes', Rule::enum(WebhookStatus::class)],
        ];
    }
}
