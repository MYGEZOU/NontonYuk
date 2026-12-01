<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// ---------------------------------------------------------------
// Web pages (server-rendered shells; all data comes from /api/*)
// ---------------------------------------------------------------
$routes->get('/', 'WebController::index');
$routes->get('booking/(:num)', 'WebController::booking/$1');
$routes->get('my-tickets', 'WebController::myTickets');
$routes->get('admin', 'WebController::admin');

// ---------------------------------------------------------------
// REST API
// ---------------------------------------------------------------
$routes->group('api', ['namespace' => 'App\Controllers\Api'], static function (RouteCollection $routes): void {
    // Auth
    $routes->post('register', 'AuthController::register');
    $routes->post('login', 'AuthController::login');
    $routes->post('logout', 'AuthController::logout', ['filter' => 'apiauth']);
    $routes->get('me', 'AuthController::me', ['filter' => 'apiauth']);

    // Public catalogue
    $routes->get('movies', 'BioskopController::movies');
    $routes->get('showtimes', 'BioskopController::showtimes');
    $routes->get('showtimes/(:num)/seats', 'BioskopController::seats/$1');
    $routes->get('studios', 'BioskopController::studios');

    // Customer
    $routes->post('bookings', 'BookingController::create', ['filter' => 'apiauth']);
    $routes->get('my-bookings', 'BookingController::index', ['filter' => 'apiauth']);

    // Admin only
    $routes->group('admin', ['filter' => 'apiauth:admin'], static function (RouteCollection $routes): void {
        $routes->get('dashboard', 'AdminController::dashboard');

        $routes->get('movies', 'AdminController::movies');
        $routes->post('movies', 'AdminController::createMovie');
        $routes->put('movies/(:num)', 'AdminController::updateMovie/$1');
        $routes->delete('movies/(:num)', 'AdminController::deleteMovie/$1');

        $routes->get('showtimes', 'AdminController::showtimes');
        $routes->post('showtimes', 'AdminController::createShowtime');
        $routes->put('showtimes/(:num)', 'AdminController::updateShowtime/$1');
        $routes->delete('showtimes/(:num)', 'AdminController::deleteShowtime/$1');

        $routes->get('bookings', 'AdminController::bookings');
    });
});
