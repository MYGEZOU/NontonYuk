<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Keeps the demo schedule aligned with "today" in Asia/Jakarta.
 *
 * Showtimes are seeded relative to the day the seed ran, so after a few days
 * every screening would be in the past. Run this command before a demo:
 *
 *   php spark nontonyuk:schedule
 */
class RefreshSchedule extends BaseCommand
{
    protected $group       = 'NontonYuk';
    protected $name        = 'nontonyuk:schedule';
    protected $description = 'Adds today/tomorrow showtimes and removes past ones without bookings.';
    protected $usage       = 'nontonyuk:schedule [--days 3]';
    protected $options     = [
        '--days' => 'How many days ahead to guarantee (default: 3).',
    ];

    /**
     * Same template as the seed data: [movie, studio, day offset, time, price].
     *
     * @var list<array{0: string, 1: string, 2: int, 3: string, 4: int}>
     */
    private const TEMPLATE = [
        ['Agak Laen 2: Misi Medan', 'CP-Studio 1', 0, '14:30', 45000],
        ['Agak Laen 2: Misi Medan', 'CP-Studio 1', 0, '19:15', 50000],
        ['Dune: Part Two', 'CP-Premiere 1', 0, '16:00', 100000],
        ['Dune: Part Two', 'CP-Premiere 1', 0, '20:00', 100000],
        ['Avengers: Secret Wars', 'CGV-Regular 1', 0, '13:00', 40000],
        ['Avengers: Secret Wars', 'CGV-Regular 1', 0, '18:45', 40000],
        ['Pengabdi Setan 3: Komuni', 'SUN-MacroXE', 0, '16:30', 50000],
        ['Pengabdi Setan 3: Komuni', 'SUN-MacroXE', 0, '21:00', 55000],
        ['Agak Laen 2: Misi Medan', 'CGV-Regular 1', 1, '15:00', 40000],
        ['Avengers: Secret Wars', 'CGV-Regular 1', 1, '18:45', 40000],
        ['Avengers: Secret Wars', 'CP-Studio 1', 1, '14:00', 45000],
        ['Agak Laen 2: Misi Medan', 'CP-Studio 1', 1, '19:15', 50000],
        ['Pengabdi Setan 3: Komuni', 'SUN-MacroXE', 1, '20:00', 55000],
        ['Dune: Part Two', 'CP-Premiere 1', 1, '16:00', 100000],
        ['Dune: Part Two', 'CP-Premiere 1', 2, '18:00', 100000],
        ['Agak Laen 2: Misi Medan', 'SUN-MacroXE', 2, '19:00', 55000],
        ['Pengabdi Setan 3: Komuni', 'CGV-Regular 1', 2, '20:30', 40000],
    ];

    public function run(array $params)
    {
        $db    = db_connect();
        $days  = max(1, (int) (CLI::getOption('days') ?? 3));
        $today = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Jakarta'));

        $removed = $db->query(
            'DELETE FROM public.showtimes sh
             WHERE sh.show_date < ?
               AND NOT EXISTS (SELECT 1 FROM public.bookings b WHERE b.showtime_id = sh.showtime_id)',
            [$today->format('Y-m-d')]
        );

        CLI::write('Jadwal lampau tanpa transaksi dihapus: ' . $db->affectedRows(), 'yellow');

        $movies  = $this->keyed('movies', 'title', 'id');
        $studios = $this->keyed('studios', 'studio_name', 'studio_id');
        $created = 0;

        foreach (self::TEMPLATE as [$movieTitle, $studioName, $offset, $time, $price]) {
            if ($offset >= $days) {
                continue;
            }

            $date = $today->modify('+' . $offset . ' day')->format('Y-m-d');

            if (! isset($movies[$movieTitle], $studios[$studioName])) {
                continue;
            }

            $exists = $db->table('showtimes')
                ->where('movie_id', $movies[$movieTitle])
                ->where('studio_id', $studios[$studioName])
                ->where('show_date', $date)
                ->where('start_time', $time . ':00')
                ->countAllResults();

            if ($exists > 0) {
                continue;
            }

            // Never create two screenings that overlap in the same studio.
            if (! $this->fits((int) $studios[$studioName], $date, $time, $this->duration($movies[$movieTitle]))) {
                CLI::write('  dilewati (bentrok): ' . $movieTitle . ' ' . $date . ' ' . $time, 'dark_gray');
                continue;
            }

            $db->table('showtimes')->insert([
                'movie_id'     => $movies[$movieTitle],
                'studio_id'    => $studios[$studioName],
                'show_date'    => $date,
                'start_time'   => $time . ':00',
                'ticket_price' => $price,
            ]);

            $created++;
        }

        CLI::write('Jadwal baru ditambahkan: ' . $created, 'green');
        CLI::write('Rentang jadwal sekarang: ' . $this->range($db), 'light_gray');
    }

    private function duration(int $movieId): int
    {
        $row = db_connect()->table('movies')->select('duration_minutes')->where('id', $movieId)->get()->getRowArray();

        return $row === null ? 120 : (int) $row['duration_minutes'];
    }

    /**
     * True when [start, start + duration + 15 min) is free in that studio.
     */
    private function fits(int $studioId, string $date, string $time, int $duration): bool
    {
        $zone  = new \DateTimeZone('Asia/Jakarta');
        $start = new \DateTimeImmutable($date . ' ' . $time, $zone);
        $end   = $start->modify('+' . ($duration + 15) . ' minutes');

        $rows = db_connect()->query(
            'SELECT sh.start_time, m.duration_minutes
             FROM public.showtimes sh
             JOIN public.movies m ON m.id = sh.movie_id
             WHERE sh.studio_id = ? AND sh.show_date = ?',
            [$studioId, $date]
        )->getResultArray();

        foreach ($rows as $row) {
            $otherStart = new \DateTimeImmutable($date . ' ' . substr((string) $row['start_time'], 0, 8), $zone);
            $otherEnd   = $otherStart->modify('+' . ((int) $row['duration_minutes'] + 15) . ' minutes');

            if ($start < $otherEnd && $otherStart < $end) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, int>
     */
    private function keyed(string $table, string $column, string $keyColumn): array
    {
        $rows = db_connect()->table($table)->select($keyColumn . ', ' . $column)->get()->getResultArray();
        $map  = [];

        foreach ($rows as $row) {
            $map[$row[$column]] = (int) $row[$keyColumn];
        }

        return $map;
    }

    private function range($db): string
    {
        $row = $db->query('SELECT min(show_date) AS first_date, max(show_date) AS last_date, count(*) AS total FROM public.showtimes')
            ->getRowArray();

        return $row['first_date'] . ' → ' . $row['last_date'] . ' (' . $row['total'] . ' jadwal)';
    }
}
