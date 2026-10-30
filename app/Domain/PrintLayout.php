<?php

namespace App\Domain;

use Illuminate\Http\Request;

final class PrintLayout
{
    /** @param array<string, string> $settings
     * @return array{paper: string, width: int, margin: int}
     */
    public static function fromRequest(Request $request, array $settings): array
    {
        $input = $request->validate(['paper' => 'nullable|in:a4,a5,receipt', 'width' => 'nullable|integer|min:58|max:100', 'margin' => 'nullable|integer|min:0|max:20']);
        $paper = $input['paper'] ?? 'a4';

        return [
            'paper' => $paper,
            'width' => (int) ($input['width'] ?? $settings['receipt_width'] ?? 80),
            'margin' => (int) ($input['margin'] ?? ($paper === 'receipt' ? 0 : 12)),
        ];
    }
}
