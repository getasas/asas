<?php

declare(strict_types=1);

namespace Modules\Consent\Http\Requests;

use App\Http\Requests\ApiMasterRequest;
use Modules\Consent\Models\ConsentDocument;

/** A draft: both languages are required, and the kind is fixed once written. */
class DocumentRequest extends ApiMasterRequest
{
    public function rules(): array
    {
        $need = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'kind'                => $this->isMethod('post') ? ['required', 'in:'.implode(',', ConsentDocument::KINDS)] : ['prohibited'],
            'title'               => [$need, 'array'],
            'title.ar'            => ['required_with:title', 'string', 'max:255'],
            'title.en'            => ['required_with:title', 'string', 'max:255'],
            'content'             => [$need, 'array'],
            'content.ar'          => ['required_with:content', 'string', 'max:100000'],
            'content.en'          => ['required_with:content', 'string', 'max:100000'],
            'requires_acceptance' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'kind'                => __('Document kind'),
            'title'               => __('Title'),
            'title.ar'            => __('Arabic title'),
            'title.en'            => __('English title'),
            'content'             => __('Text'),
            'content.ar'          => __('Arabic text'),
            'content.en'          => __('English text'),
            'requires_acceptance' => __('Users must accept again'),
        ];
    }
}
