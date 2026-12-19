<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

/**
 * "Upload New File": the dataset, its first file and the delivery details.
 */
class StoreFileRequest extends DctFormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return $this->datasetRules()
            + $this->deliveryRules(['sender_last_name', 'received_by', 'received_at'])
            + $this->uploadRules();
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return $this->idRangeChecks();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->datasetMessages() + $this->uploadMessages();
    }
}
