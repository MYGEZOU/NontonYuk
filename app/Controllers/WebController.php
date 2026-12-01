<?php

namespace App\Controllers;

/**
 * Renders the page shells. Every piece of data is fetched by the frontend
 * through /api/*, so these actions only pass routing context to the view.
 */
class WebController extends BaseController
{
    public function index()
    {
        return view('home', [
            'pageTitle'   => 'NontonYuk — Pesan Tiket Bioskop Medan Tanpa Antre',
            'activePage'  => 'now',
        ]);
    }

    public function booking(int $movieId)
    {
        return view('booking', [
            'pageTitle'       => 'Pilih Kursi — NontonYuk',
            'activePage'      => 'booking',
            'movieId'         => $movieId,
            'initialShowtime' => (int) ($this->request->getGet('showtime') ?? 0),
        ]);
    }

    public function myTickets()
    {
        return view('my_tickets', [
            'pageTitle'  => 'Tiket Saya — NontonYuk',
            'activePage' => 'tickets',
        ]);
    }

    public function admin()
    {
        return view('admin/dashboard', [
            'pageTitle'  => 'Dashboard Admin — NontonYuk',
            'activePage' => 'admin',
        ]);
    }
}
