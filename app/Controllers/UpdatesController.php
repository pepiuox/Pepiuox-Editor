<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Services\AuditService;
use App\Services\UpdateService;

/**
 * Actualización de la plataforma desde el panel.
 *
 * Solo el rol `Super admin` puede ver el estado y ejecutar la actualización.
 * La comprobación se repite aquí además del mapa de permisos: un permiso
 * concedido por error a otro rol no debe abrir esta pantalla.
 *
 * @package App\Controllers
 */
final class UpdatesController
{
    public function index(Request $req): void
    {
        $this->requireSuperAdmin();
        $status = UpdateService::status();
        Response::render(View::render('updates.index', compact('status')));
    }

    public function run(Request $req): void
    {
        $this->requireSuperAdmin();
        csrf_guard();

        $result = UpdateService::update([
            'admin_user' => (string) $req->post('db_admin_user', ''),
            'admin_pass' => (string) $req->post('db_admin_pass', ''),
        ]);

        if (!empty($result['ok'])) {
            AuditService::log(
                Auth::id(),
                'platform_updated',
                (string) ($result['message'] ?? 'Actualización ejecutada'),
                'updates'
            );
            Session::flash('flash.success', (string) $result['message']);
            foreach (($result['messages'] ?? []) as $line) {
                Session::flash('flash.info', (string) $line);
            }
        } else {
            AuditService::log(
                Auth::id(),
                'platform_update_failed',
                (string) ($result['message'] ?? 'Error al actualizar'),
                'updates'
            );
            Session::flash('flash.error', (string) ($result['message'] ?? 'No se pudo actualizar la plataforma.'));
        }

        Response::redirect(url('admin/updates'));
    }

    private function requireSuperAdmin(): void
    {
        $user = Auth::user();
        if (!Auth::check() || Auth::role() !== 'Super admin' || !$user || ($user['role'] ?? '') !== 'Super admin') {
            Response::abort(403, 'Solo el Super admin puede actualizar la plataforma.');
        }
    }
}
