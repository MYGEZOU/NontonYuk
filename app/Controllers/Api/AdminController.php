<?php

namespace App\Controllers\Api;

use CodeIgniter\Database\Exceptions\DatabaseException;

/**
 * Admin area: statistics, movie CRUD, showtime CRUD and transaction logs.
 */
class AdminController extends BaseApiController
{
    private const CLEANUP_MINUTES = 15;

    public function dashboard()
    {
        $db    = db_connect();
        $today = self::jakartaNow()->format('Y-m-d');

        $revenue = (float) $db->query(
            "SELECT COALESCE(SUM(total_price), 0) AS total FROM public.bookings WHERE payment_status = 'PAID'"
        )->getRowArray()['total'];

        $tickets = (int) $db->query(
            "SELECT COUNT(*) AS total
             FROM public.booking_seats bs
             JOIN public.bookings b ON b.booking_id = bs.booking_id
             WHERE b.payment_status = 'PAID'"
        )->getRowArray()['total'];

        $totalMovies = (int) $db->table('movies')->countAllResults();

        $todayShowtimes = (int) $db->table('showtimes')->where('show_date', $today)->countAllResults();

        $chart = $db->query(
            "SELECT d::date AS day, COALESCE(SUM(b.total_price), 0) AS revenue
             FROM generate_series((? )::date - 6, (?)::date, interval '1 day') AS d
             LEFT JOIN public.bookings b
                    ON b.booking_time::date = d::date AND b.payment_status = 'PAID'
             GROUP BY d
             ORDER BY d ASC",
            [$today, $today]
        )->getResultArray();

        $series = array_map(static fn (array $row) => [
            'date'    => (string) $row['day'],
            'revenue' => self::toFloat($row['revenue']),
        ], $chart);

        return $this->ok([
            'stats' => [
                'revenue'         => $revenue,
                'tickets_sold'    => $tickets,
                'total_movies'    => $totalMovies,
                'today_showtimes' => $todayShowtimes,
            ],
            'revenue_7_days' => $series,
            'today'          => $today,
        ], 'Ringkasan dashboard berhasil dimuat.');
    }

    // -----------------------------------------------------------------
    // Movies
    // -----------------------------------------------------------------

    public function movies()
    {
        $rows = db_connect()->query(
            'SELECT * FROM public.v_movies_lengkap_3nf ORDER BY title ASC'
        )->getResultArray();

        $genres = db_connect()->table('genres')
            ->select('genre_id, genre_name, genre_description')
            ->orderBy('genre_name', 'ASC')
            ->get()
            ->getResultArray();

        return $this->ok([
            'movies' => array_map(fn (array $row) => $this->presentMovie($row), $rows),
            'genres' => array_map(static fn (array $row) => [
                'genre_id'   => self::toInt($row['genre_id']),
                'genre_name' => $row['genre_name'],
                'genre_description' => $row['genre_description'],
            ], $genres),
        ], 'Daftar film berhasil dimuat.');
    }

    public function createMovie()
    {
        $input = $this->payload();

        if (($errors = $this->validateMovie($input)) !== []) {
            return $this->fail('Data film belum lengkap.', $errors, 422);
        }

        $db = db_connect();
        $db->transException(true)->transStart();

        $db->table('movies')->insert($this->movieColumns($input));
        $movieId = (int) $db->insertID();

        $this->syncGenres($movieId, $input['genre_ids'] ?? []);
        $db->transCommit();

        return $this->created(['movie' => $this->findMovie($movieId)], 'Film berhasil ditambahkan.');
    }

    public function updateMovie($id = null)
    {
        $movieId = (int) $id;
        $input   = $this->payload();
        $existing = $this->findMovie($movieId);

        if ($existing === null) {
            return $this->fail('Film tidak ditemukan.', [], 404);
        }

        if (($errors = $this->validateMovie($input)) !== []) {
            return $this->fail('Data film belum lengkap.', $errors, 422);
        }

        $db = db_connect();
        $db->transException(true)->transStart();

        $db->table('movies')->where('id', $movieId)->update($this->movieColumns($input));

        if (array_key_exists('genre_ids', $input)) {
            $this->syncGenres($movieId, $input['genre_ids']);
        }

        $db->transCommit();

        return $this->ok(['movie' => $this->findMovie($movieId)], 'Film berhasil diperbarui.');
    }

    public function deleteMovie($id = null)
    {
        $movieId = (int) $id;
        $db      = db_connect();

        if ($this->findMovie($movieId) === null) {
            return $this->fail('Film tidak ditemukan.', [], 404);
        }

        $showtimes = $db->table('showtimes')->where('movie_id', $movieId)->countAllResults();

        if ($showtimes > 0) {
            return $this->fail(
                'Film ini masih punya ' . $showtimes . ' jadwal. Hapus jadwalnya terlebih dahulu.',
                ['movie_id' => 'Masih ada jadwal aktif.'],
                409
            );
        }

        $db->table('movies')->where('id', $movieId)->delete();

        return $this->ok(['movie_id' => $movieId], 'Film berhasil dihapus.');
    }

    // -----------------------------------------------------------------
    // Showtimes
    // -----------------------------------------------------------------

    public function showtimes()
    {
        $rows = db_connect()->query(
            'SELECT sh.showtime_id, sh.show_date, sh.start_time, sh.ticket_price,
                    sh.movie_id, sh.studio_id,
                    m.title AS movie_title, m.duration_minutes, m.age_rating, m.poster_path,
                    st.cinema_name, st.kecamatan, st.studio_name, st.studio_type,
                    (SELECT count(*) FROM public.bookings b WHERE b.showtime_id = sh.showtime_id) AS bookings_count
             FROM public.showtimes sh
             JOIN public.movies m ON m.id = sh.movie_id
             JOIN public.studios st ON st.studio_id = sh.studio_id
             ORDER BY sh.show_date DESC, sh.start_time ASC'
        )->getResultArray();

        $showtimes = array_map(static fn (array $row) => [
            'showtime_id'     => self::toInt($row['showtime_id']),
            'movie_id'        => self::toInt($row['movie_id']),
            'studio_id'       => self::toInt($row['studio_id']),
            'movie_title'     => $row['movie_title'],
            'duration_minutes'=> self::toInt($row['duration_minutes']),
            'age_rating'      => $row['age_rating'],
            'poster_path'     => $row['poster_path'],
            'cinema_name'     => $row['cinema_name'],
            'kecamatan'       => $row['kecamatan'],
            'studio_name'     => $row['studio_name'],
            'studio_type'     => $row['studio_type'],
            'show_date'       => $row['show_date'],
            'start_time'      => substr((string) $row['start_time'], 0, 5),
            'ticket_price'    => self::toFloat($row['ticket_price']),
            'bookings_count'  => self::toInt($row['bookings_count']),
        ], $rows);

        return $this->ok(['showtimes' => $showtimes], 'Daftar jadwal berhasil dimuat.');
    }

    public function createShowtime()
    {
        $input = $this->payload();

        if (($result = $this->prepareShowtime($input)) instanceof \CodeIgniter\HTTP\ResponseInterface) {
            return $result;
        }

        [$movie, $studio, $payload] = $result;

        if (($conflict = $this->findOverlap($studio, $payload['show_date'], $payload['start_time'], $movie)) !== null) {
            return $this->overlapResponse($conflict);
        }

        $db = db_connect();
        $db->table('showtimes')->insert($payload);

        return $this->created([
            'showtime_id' => (int) $db->insertID(),
            'show_date'   => $payload['show_date'],
            'start_time'  => substr($payload['start_time'], 0, 5),
            'movie_title' => $movie['title'],
            'studio_name' => $studio['studio_name'],
        ], 'Jadwal berhasil ditambahkan.');
    }

    public function updateShowtime($id = null)
    {
        $showtimeId = (int) $id;
        $db         = db_connect();

        $existing = $db->table('showtimes')->where('showtime_id', $showtimeId)->get()->getRowArray();

        if ($existing === null) {
            return $this->fail('Jadwal tidak ditemukan.', [], 404);
        }

        $input = $this->payload();

        if (($result = $this->prepareShowtime($input)) instanceof \CodeIgniter\HTTP\ResponseInterface) {
            return $result;
        }

        [$movie, $studio, $payload] = $result;

        if (($conflict = $this->findOverlap($studio, $payload['show_date'], $payload['start_time'], $movie, $showtimeId)) !== null) {
            return $this->overlapResponse($conflict);
        }

        $db->table('showtimes')->where('showtime_id', $showtimeId)->update($payload);

        return $this->ok([
            'showtime_id' => $showtimeId,
            'show_date'   => $payload['show_date'],
            'start_time'  => substr($payload['start_time'], 0, 5),
            'movie_title' => $movie['title'],
            'studio_name' => $studio['studio_name'],
        ], 'Jadwal berhasil diperbarui.');
    }

    public function deleteShowtime($id = null)
    {
        $showtimeId = (int) $id;
        $db         = db_connect();

        if ($db->table('showtimes')->where('showtime_id', $showtimeId)->countAllResults() === 0) {
            return $this->fail('Jadwal tidak ditemukan.', [], 404);
        }

        $bookings = $db->table('bookings')->where('showtime_id', $showtimeId)->countAllResults();

        if ($bookings > 0) {
            return $this->fail(
                'Jadwal ini sudah punya ' . $bookings . ' transaksi sehingga tidak bisa dihapus.',
                ['showtime_id' => 'Batalkan atau pindahkan transaksi terlebih dahulu.'],
                409
            );
        }

        $db->table('showtimes')->where('showtime_id', $showtimeId)->delete();

        return $this->ok(['showtime_id' => $showtimeId], 'Jadwal berhasil dihapus.');
    }

    // -----------------------------------------------------------------
    // Transactions
    // -----------------------------------------------------------------

    public function bookings()
    {
        $db     = db_connect();
        $sql    = "SELECT b.booking_code, b.booking_time, b.customer_name, b.customer_email,
                          b.total_price, b.payment_status,
                          sh.show_date, sh.start_time,
                          m.title AS movie_title,
                          st.cinema_name, st.studio_name,
                          string_agg(se.seat_code, ', ' ORDER BY se.row_label, se.seat_number) AS seat_codes,
                          count(bs.booking_seat_id) AS seat_count
                   FROM public.bookings b
                   JOIN public.showtimes sh ON sh.showtime_id = b.showtime_id
                   JOIN public.movies m ON m.id = sh.movie_id
                   JOIN public.studios st ON st.studio_id = sh.studio_id
                   LEFT JOIN public.booking_seats bs ON bs.booking_id = b.booking_id
                   LEFT JOIN public.seats se ON se.seat_id = bs.seat_id
                   WHERE 1 = 1";
        $params = [];

        $date = trim((string) ($this->request->getGet('date') ?? ''));

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            $sql .= ' AND b.booking_time::date = ?';
            $params[] = $date;
        }

        $search = trim((string) ($this->request->getGet('search') ?? ''));

        if ($search !== '') {
            $sql .= ' AND b.booking_code ILIKE ?';
            $params[] = '%' . $search . '%';
        }

        $sql .= ' GROUP BY b.booking_id, sh.show_date, sh.start_time, m.title, st.cinema_name, st.studio_name
                  ORDER BY b.booking_time DESC';

        $rows = $db->query($sql, $params)->getResultArray();

        $bookings = array_map(static fn (array $row) => [
            'booking_code'   => $row['booking_code'],
            'booking_time'   => $row['booking_time'],
            'customer_name'  => $row['customer_name'],
            'customer_email' => $row['customer_email'],
            'total_price'    => self::toFloat($row['total_price']),
            'payment_status' => $row['payment_status'],
            'movie_title'    => $row['movie_title'],
            'cinema_name'    => $row['cinema_name'],
            'studio_name'    => $row['studio_name'],
            'show_date'      => $row['show_date'],
            'start_time'     => substr((string) $row['start_time'], 0, 5),
            'seat_codes'     => self::toList($row['seat_codes']),
            'seat_count'     => self::toInt($row['seat_count']),
        ], $rows);

        $revenue = 0.0;

        foreach ($bookings as $booking) {
            if ($booking['payment_status'] === 'PAID') {
                $revenue += $booking['total_price'];
            }
        }

        return $this->ok([
            'bookings' => $bookings,
            'summary'  => ['total_transactions' => count($bookings), 'revenue' => $revenue],
        ], 'Transaksi berhasil dimuat.');
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    /**
     * @return array<string, string>
     */
    private function validateMovie(array $input): array
    {
        $rules = [
            'title'             => ['label' => 'Judul film', 'rules' => 'required|max_length[255]'],
            'original_title'    => ['label' => 'Judul asli', 'rules' => 'required|max_length[255]'],
            'release_date'      => ['label' => 'Tanggal rilis', 'rules' => 'required|valid_date[Y-m-d]'],
            'original_language' => ['label' => 'Bahasa', 'rules' => 'required|max_length[10]'],
            'duration_minutes'  => ['label' => 'Durasi', 'rules' => 'required|integer|greater_than[0]|less_than[600]'],
            'age_rating'        => ['label' => 'Rating usia', 'rules' => 'required|in_list[SU,R13+,D17+,D21+]'],
            'vote_average'      => ['label' => 'Rating', 'rules' => 'permit_empty|numeric|greater_than[-1]|less_than[10.001]'],
            'vote_count'        => ['label' => 'Jumlah vote', 'rules' => 'permit_empty|is_natural'],
            'popularity'        => ['label' => 'Popularitas', 'rules' => 'permit_empty|numeric|greater_than[-1]'],
            'poster_path'       => ['label' => 'Poster', 'rules' => 'permit_empty|max_length[255]'],
            'backdrop_path'     => ['label' => 'Backdrop', 'rules' => 'permit_empty|max_length[255]'],
            'overview'          => ['label' => 'Sinopsis', 'rules' => 'required|min_length[20]'],
        ];

        $messages = $this->indonesianMessages($rules);
        $messages['vote_count']['is_natural'] = 'Jumlah vote harus bilangan bulat positif.';

        $valid = $this->validate($rules, $messages);

        if (! $valid) {
            return $this->validationErrors();
        }

        $errors = [];

        if (array_key_exists('genre_ids', $input)) {
            if (! is_array($input['genre_ids']) || $input['genre_ids'] === []) {
                $errors['genre_ids'] = 'Pilih minimal satu genre.';
            } else {
                $ids     = array_map('intval', $input['genre_ids']);
                $found   = db_connect()->table('genres')->whereIn('genre_id', $ids)->countAllResults();

                if ($found !== count(array_unique($ids))) {
                    $errors['genre_ids'] = 'Ada genre yang tidak dikenal.';
                }
            }
        }

        return $errors;
    }

    /**
     * @return array<string, mixed>
     */
    private function movieColumns(array $input): array
    {
        return [
            'title'             => trim((string) $input['title']),
            'original_title'    => trim((string) $input['original_title']),
            'release_date'      => $input['release_date'],
            'original_language' => trim((string) $input['original_language']),
            'duration_minutes'  => (int) $input['duration_minutes'],
            'age_rating'        => $input['age_rating'],
            'vote_average'      => (float) ($input['vote_average'] ?? 0),
            'vote_count'        => (int) ($input['vote_count'] ?? 0),
            'popularity'        => (float) ($input['popularity'] ?? 0),
            'poster_path'       => trim((string) ($input['poster_path'] ?? '')),
            'backdrop_path'     => trim((string) ($input['backdrop_path'] ?? '')),
            'overview'          => trim((string) $input['overview']),
        ];
    }

    private function syncGenres(int $movieId, array $genreIds): void
    {
        $db = db_connect();
        $db->table('movie_genres')->where('movie_id', $movieId)->delete();

        $rows = [];

        foreach (array_unique(array_map('intval', $genreIds)) as $genreId) {
            if ($genreId > 0) {
                $rows[] = ['movie_id' => $movieId, 'genre_id' => $genreId];
            }
        }

        if ($rows !== []) {
            $db->table('movie_genres')->insertBatch($rows);
        }
    }

    private function findMovie(int $movieId): ?array
    {
        $row = db_connect()->table('v_movies_lengkap_3nf')
            ->where('movie_id', $movieId)
            ->get()
            ->getRowArray();

        return $row === null ? null : $this->presentMovie($row);
    }

    /**
     * Validates movie/studio references and normalises the payload.
     *
     * @return array{0: array, 1: array, 2: array}|\\CodeIgniter\\HTTP\\ResponseInterface
     */
    private function prepareShowtime(array $input)
    {
        $rules = [
            'movie_id'     => ['label' => 'Film', 'rules' => 'required|integer'],
            'studio_id'    => ['label' => 'Studio', 'rules' => 'required|integer'],
            'show_date'    => ['label' => 'Tanggal', 'rules' => 'required|valid_date[Y-m-d]'],
            'start_time'   => ['label' => 'Jam tayang', 'rules' => 'required|regex_match[/^([01][0-9]|2[0-3]):[0-5][0-9]$/]'],
            'ticket_price' => ['label' => 'Harga tiket', 'rules' => 'required|numeric|greater_than[0]'],
        ];

        if (! $this->validate($rules, $this->indonesianMessages($rules))) {
            return $this->fail('Data jadwal belum lengkap.', $this->validationErrors(), 422);
        }

        $db       = db_connect();
        $movie    = $db->table('movies')->select('id, title, duration_minutes')->where('id', (int) $input['movie_id'])->get()->getRowArray();
        $studio   = $db->table('studios')->select('studio_id, cinema_name, studio_name')->where('studio_id', (int) $input['studio_id'])->get()->getRowArray();

        $errors = [];

        if ($movie === null) {
            $errors['movie_id'] = 'Film tidak ditemukan.';
        }

        if ($studio === null) {
            $errors['studio_id'] = 'Studio tidak ditemukan.';
        }

        if ($errors !== []) {
            return $this->fail('Data jadwal belum lengkap.', $errors, 422);
        }

        return [$movie, $studio, [
            'movie_id'     => (int) $movie['id'],
            'studio_id'    => (int) $studio['studio_id'],
            'show_date'    => $input['show_date'],
            'start_time'   => $input['start_time'] . ':00',
            'ticket_price' => (float) $input['ticket_price'],
        ]];
    }

    /**
     * Returns the conflicting showtime, if any, for the same studio and date.
     *
     * A 15 minute cleaning buffer is applied to both the new and the existing
     * screening so back-to-back films never overlap.
     */
    private function findOverlap(array $studio, string $date, string $time, array $movie, ?int $ignoreShowtimeId = null): ?array
    {
        $sql    = 'SELECT sh.showtime_id, sh.start_time, m.title, m.duration_minutes
                   FROM public.showtimes sh
                   JOIN public.movies m ON m.id = sh.movie_id
                   WHERE sh.studio_id = ? AND sh.show_date = ?';
        $params = [(int) $studio['studio_id'], $date];

        if ($ignoreShowtimeId !== null) {
            $sql .= ' AND sh.showtime_id <> ?';
            $params[] = $ignoreShowtimeId;
        }

        $rows  = db_connect()->query($sql, $params)->getResultArray();
        $start = self::startsAt($date, $time);
        $end   = $start->modify('+' . ((int) $movie['duration_minutes'] + self::CLEANUP_MINUTES) . ' minutes');

        foreach ($rows as $row) {
            $otherStart = self::startsAt($date, (string) $row['start_time']);
            $otherEnd   = $otherStart->modify('+' . ((int) $row['duration_minutes'] + self::CLEANUP_MINUTES) . ' minutes');

            if ($start < $otherEnd && $otherStart < $end) {
                return [
                    'movie_title' => $row['title'],
                    'start_time'  => substr((string) $row['start_time'], 0, 5),
                    'end_time'    => $otherEnd->format('H:i'),
                ];
            }
        }

        return null;
    }

    private function overlapResponse(array $conflict)
    {
        return $this->fail(
            sprintf(
                'Jadwal bentrok dengan "%s" (%s-%s). Beri jeda minimal %d menit antar film.',
                $conflict['movie_title'],
                $conflict['start_time'],
                $conflict['end_time'],
                self::CLEANUP_MINUTES
            ),
            ['start_time' => 'Pilih jam lain atau studio berbeda.'],
            409
        );
    }
}
