<?php

namespace App\Http\Requests\Settings;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],

            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($this->user()->id),
            ],

            // Tipe dibaca dari isi berkas. Formulir mengirim null bila foto tidak diganti.
            'profile_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'profile_image.image' => 'Foto harus berupa gambar JPG, JPEG, PNG, atau WEBP.',
            'profile_image.mimes' => 'Foto harus berupa gambar JPG, JPEG, PNG, atau WEBP.',
            'profile_image.max' => 'Ukuran foto maksimal 2 MB.',
            'profile_image.uploaded' => 'Foto gagal diunggah. Ukuran maksimal 2 MB.',
        ];
    }
}
