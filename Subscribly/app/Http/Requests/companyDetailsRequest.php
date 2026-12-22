<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class companyDetailsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; //allow the request to proceed
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */


     protected function prepareForValidation()
    {
        try {
            $this->merge([
                'tenant_id' => decrypt($this->tenant_id),
            ]);
        } catch (\Exception $e) {
            // Let the validation fail later if decryption doesn't work
            $this->merge([
                'tenant_id' => null,
            ]);
        }

        if ($this->taxType !== 'gst') {
            $this->merge([
                'gstin' => null,
            ]);
        }

    }
    public function rules(): array
    {
        return [
            'tenant_id' => 'required|exists:tenants,id',
            'address' => 'required|string|max:255',
            'businessType' => 'required|string|max:255',
            'taxType' => 'required|string|in:gst,vat,no_tax,other',
            'city' => 'required|string|max:100',
            'gstin' => [
                'required_if:taxType,gst',
                'nullable',
                'string',
                'size:15',
                'max:15',
                'unique:company_details,gstin',
                'regex:/^[A-Za-z0-9]+$/', // Alphanumeric only
            ],
            'industry' => 'required|string|max:255',
            'pan' => [
                
                'string',
                'max:10',
                'unique:company_details,pan',
                'regex:/^[A-Za-z0-9]+$/', // Alphanumeric only
            ],
            'pincode' => 'required|string|max:10',
            'state' => 'required|string|max:100',
        ];
    }

    public function messages(): array
    {
        return [
            'gstin.required_if' => 'GSTIN is required when tax type is GST.',
            'gstin.size' => 'The GSTIN must be exactly 15 characters.',
            'gstin.regex' => 'The GSTIN must not contain special characters.',
            'pan.regex' => 'The PAN must not contain special characters.',
        ];
    }
}
