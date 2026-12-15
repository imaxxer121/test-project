<?php

namespace App\Modules\Webhooks\Http;

use App\Modules\Webhooks\DemoScenario;
use App\Modules\Webhooks\WebhookType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use JsonException;

/**
 * Validate the small, synthetic payment notification contract.
 */
final class DemoDeliveryRequest extends FormRequest
{
    /**
     * Decode the same bytes that were used to verify the signature.
     *
     * @return array{event: mixed}
     */
    public function validationData(): array
    {
        try {
            return ['event' => json_decode($this->getContent(), true, 16, JSON_THROW_ON_ERROR)];
        } catch (JsonException) {
            abort(400, 'Malformed webhook JSON.');
        }
    }

    /**
     * Require only synthetic fields used by the processor.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'event' => ['required', 'array:id,type,payment_reference,amount_cents,currency,scenario'],
            'event.id' => ['required', 'string', 'max:80', 'regex:/\Ademo_[a-z0-9_-]+\z/'],
            'event.type' => ['required', Rule::enum(WebhookType::class)],
            'event.payment_reference' => ['required', 'string', 'max:80', 'regex:/\Apay_demo_[a-z0-9_-]+\z/'],
            'event.amount_cents' => ['required', 'integer:strict', 'min:1', 'max:100000000'],
            'event.currency' => ['required', 'in:USD,EUR,GBP'],
            'event.scenario' => ['required', Rule::enum(DemoScenario::class)],
        ];
    }
}
