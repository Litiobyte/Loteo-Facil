<?php

namespace App\Domain\Imports\Services;

use App\Models\ExpenseCategory;
use Illuminate\Support\Str;

/**
 * Resuelve el nombre de una categoría de gasto proveniente de un archivo de
 * importación al ID interno. El archivo trae nombres, no IDs: son internos de
 * cada instalación. La coincidencia es flexible (sin acentos ni mayúsculas,
 * por tokens completos y por raíz compartida, p. ej. "contador" → "Contabilidad").
 */
class ExpenseCategoryResolver
{
    /** @var array<int, string> Categorías activas: id => nombre. */
    private array $names;

    /** @var array<int, true> Todos los IDs existentes (compatibilidad numérica heredada). */
    private array $knownIds;

    public function __construct()
    {
        $categories = ExpenseCategory::query()->get(['id', 'name', 'is_active']);
        $this->names = $categories->where('is_active', true)->sortBy('id')->pluck('name', 'id')->all();
        $this->knownIds = $categories->mapWithKeys(fn (ExpenseCategory $category): array => [$category->id => true])->all();
    }

    /** @return array<int, string> id => nombre de las categorías activas. */
    public function options(): array
    {
        return $this->names;
    }

    /** @return array{0: ?int, 1: ?string} */
    public function resolve(string $value): array
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return [null, null];
        }
        if (ctype_digit($trimmed)) {
            $id = (int) $trimmed;
            if (isset($this->knownIds[$id])) {
                return [$id, null];
            }

            return [null, $this->unrecognized($trimmed)];
        }

        $normalized = $this->asciiLower($trimmed);
        $candidates = [];
        foreach ($this->names as $id => $name) {
            if ($this->asciiLower($name) === $normalized) {
                return [$id, null];
            }
        }
        foreach ($this->names as $id => $name) {
            if ($this->matchesByTokens($normalized, $name)) {
                $candidates[] = $id;
            }
        }
        if ($candidates === []) {
            foreach ($this->names as $id => $name) {
                if ($this->matchesLoosely($normalized, $name)) {
                    $candidates[] = $id;
                }
            }
        }
        if (count($candidates) === 1) {
            return [$candidates[0], null];
        }
        if (count($candidates) > 1) {
            $names = implode(', ', array_map(fn (int $id): string => $this->names[$id], $candidates));

            return [null, 'Categoría de gasto ambigua "'.$trimmed.'". Coincidencias: '.$names.'.'];
        }

        return [null, $this->unrecognized($trimmed)];
    }

    private function unrecognized(string $value): string
    {
        return 'Categoría de gasto "'.$value.'" no reconocida. Categorías disponibles: '.implode(', ', $this->names).'.';
    }

    /** Todos los tokens de la entrada deben existir como palabras completas del nombre. */
    private function matchesByTokens(string $normalizedInput, string $name): bool
    {
        $tokens = preg_split('/[^a-z0-9]+/', $normalizedInput, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($tokens === []) {
            return false;
        }
        $words = preg_split('/[^a-z0-9]+/', $this->asciiLower($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_intersect($tokens, $words) === $tokens;
    }

    /** Raíz compartida (≥5 letras) o distancia de edición mínima: tolera variantes como "contador". */
    private function matchesLoosely(string $normalizedInput, string $name): bool
    {
        if (levenshtein($normalizedInput, $this->asciiLower($name)) <= 2) {
            return true;
        }
        $words = preg_split('/[^a-z0-9]+/', $this->asciiLower($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $tokens = preg_split('/[^a-z0-9]+/', $normalizedInput, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($tokens as $token) {
            if (mb_strlen($token) < 5) {
                continue;
            }
            foreach ($words as $word) {
                if (mb_strlen($word) < 5) {
                    continue;
                }
                if (strspn($token ^ $word, "\0") >= 5) {
                    return true;
                }
            }
        }

        return false;
    }

    private function asciiLower(string $value): string
    {
        return Str::ascii(mb_strtolower(trim($value)));
    }
}
