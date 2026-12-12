<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\DTOs\PaymentWebhookData;
use App\Enums\WebhookEventType;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

final class PaymentWebhookRequest extends FormRequest
{
    /** The signature middleware is the authorization for this route. */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', Rule::enum(WebhookEventType::class)],
            'created' => ['required', 'integer', 'min:0'],
            'data' => ['required', 'array'],
            'data.contribution_id' => ['required', 'string', 'max:64'],
            'data.amount_cents' => ['required', 'integer', 'min:1', 'max:100000000'],
        ];
    }

    public function toData(): PaymentWebhookData
    {
        return new PaymentWebhookData(
            eventId: $this->string('id')->value(),
            type: WebhookEventType::from($this->string('type')->value()),
            createdAt: $this->integer('created'),
            contributionReference: $this->string('data.contribution_id')->value(),
            amountCents: $this->integer('data.amount_cents'),
        );
    }

    /** Always answer JSON (the provider does not send Accept headers); never echo input back. */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Invalid payload.',
            'fields' => array_keys($validator->errors()->messages()),
        ], 422));
    }
}
