<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Shared response envelope and PostgreSQL value normalisation.
 *
 * The CI4 Postgre driver hands back numerics as strings and booleans as
 * 't'/'f', so every payload is normalised here before it leaves the API.
 */
abstract class BaseApiController extends BaseController
{
    protected function ok($data = null, string $message = 'Berhasil', int $code = 200): ResponseInterface
    {
        return $this->response->setStatusCode($code)->setJSON([
            'status'  => true,
            'message' => $message,
            'data'    => $data,
        ]);
    }

    protected function created($data = null, string $message = 'Berhasil dibuat'): ResponseInterface
    {
        return $this->ok($data, $message, 201);
    }

    /**
     * @param array<string, string> $errors field => message
     */
    protected function fail(string $message, array $errors = [], int $code = 422, array $extra = []): ResponseInterface
    {
        return $this->response->setStatusCode($code)->setJSON(array_merge([
            'status'  => false,
            'message' => $message,
            'errors'  => $errors === [] ? new \stdClass() : $errors,
        ], $extra));
    }

    protected function validationErrors(): array
    {
        return $this->validator === null ? [] : $this->validator->getErrors();
    }

    // -----------------------------------------------------------------
    // Casting helpers
    // -----------------------------------------------------------------

    protected static function toFloat($value): float
    {
        return $value === null ? 0.0 : (float) $value;
    }

    protected static function toInt($value): int
    {
        return $value === null ? 0 : (int) $value;
    }

    protected static function toBool($value): bool
    {
        return $value === true || $value === 't' || $value === 'true' || $value === 1 || $value === '1';
    }

    /**
     * "Action, Drama, Sci-Fi" -> ['Action', 'Drama', 'Sci-Fi']
     *
     * @return list<string>
     */
    protected static function toList(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $value)), static fn ($v) => $v !== ''));
    }

    // -----------------------------------------------------------------
    // Presenters (single source of truth for JSON field names)
    // -----------------------------------------------------------------

    protected function presentMovie(array $row): array
    {
        return [
            'movie_id'          => self::toInt($row['movie_id']),
            'title'             => $row['title'],
            'original_title'    => $row['original_title'],
            'release_date'      => $row['release_date'],
            'original_language' => $row['original_language'],
            'duration_minutes'  => self::toInt($row['duration_minutes']),
            'age_rating'        => $row['age_rating'],
            'vote_average'      => self::toFloat($row['vote_average']),
            'vote_count'        => self::toInt($row['vote_count']),
            'popularity'        => self::toFloat($row['popularity']),
            'genre_ids'         => array_map('intval', self::toList($row['genre_ids'] ?? null)),
            'genre_names'       => self::toList($row['genre_names'] ?? null),
            'poster_path'       => $row['poster_path'],
            'backdrop_path'     => $row['backdrop_path'],
            'overview'          => $row['overview'],
        ];
    }

    protected function presentShowtime(array $row): array
    {
        return [
            'showtime_id'     => self::toInt($row['showtime_id']),
            'movie_id'        => self::toInt($row['movie_id']),
            'movie_title'     => $row['movie_title'],
            'age_rating'      => $row['age_rating'],
            'duration_minutes'=> self::toInt($row['duration_minutes']),
            'poster_path'     => $row['poster_path'],
            'show_date'       => $row['show_date'],
            'start_time'      => substr((string) $row['start_time'], 0, 5),
            'studio_id'       => self::toInt($row['studio_id']),
            'cinema_name'     => $row['cinema_name'],
            'kecamatan'       => $row['kecamatan'],
            'studio_name'     => $row['studio_name'],
            'studio_type'     => $row['studio_type'],
            'ticket_price'    => self::toFloat($row['ticket_price']),
            'total_capacity'  => self::toInt($row['total_capacity']),
            'seats_booked'    => self::toInt($row['seats_booked']),
            'seats_available' => self::toInt($row['seats_available']),
        ];
    }

    /**
     * Reads a JSON body (or a regular form post as a fallback).
     */
    protected function payload(): array
    {
        $json = $this->request->getJSON(true);

        if (is_array($json)) {
            return $json;
        }

        return (array) $this->request->getPost();
    }

    // -----------------------------------------------------------------
    // Time helpers — every business rule uses Asia/Jakarta
    // -----------------------------------------------------------------

    protected static function jakartaNow(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta'));
    }

    protected static function startsAt(string $date, string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable(
            trim($date) . ' ' . substr(trim($time), 0, 8),
            new \DateTimeZone('Asia/Jakarta')
        );
    }

    // -----------------------------------------------------------------
    // Validation messages
    // -----------------------------------------------------------------

    /**
     * Builds Indonesian messages for CI4 rule names using the field labels.
     *
     * @param array<string, array{label: string, rules: string}> $rules
     *
     * @return array<string, array<string, string>> field => rule => message
     */
    protected function indonesianMessages(array $rules): array
    {
        $templates = [
            'required'     => '{field} wajib diisi.',
            'min_length'   => '{field} minimal {param} karakter.',
            'max_length'   => '{field} maksimal {param} karakter.',
            'valid_email'  => 'Format email tidak valid.',
            'is_unique'    => '{field} sudah terdaftar.',
            'numeric'      => '{field} harus berupa angka.',
            'integer'      => '{field} harus berupa bilangan bulat.',
            'greater_than' => '{field} harus lebih besar dari {param}.',
            'less_than'    => '{field} harus lebih kecil dari {param}.',
            'in_list'      => '{field} harus salah satu dari: {param}.',
            'regex_match'  => 'Format {field} tidak valid.',
            'valid_date'   => 'Format {field} tidak valid (YYYY-MM-DD).',
            'valid_time'   => 'Format {field} tidak valid (HH:MM).',
            'is_natural_no_zero' => '{field} tidak valid.',
        ];

        $messages = [];

        foreach ($rules as $field => $definition) {
            $label = $definition['label'] ?? $field;

            foreach (explode('|', $definition['rules']) as $rule) {
                $name = explode('[', $rule)[0];

                if (isset($templates[$name])) {
                    $messages[$field][$name] = str_replace('{field}', $label, $templates[$name]);
                }
            }
        }

        return $messages;
    }
}
