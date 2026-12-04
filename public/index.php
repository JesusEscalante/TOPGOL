<?php
declare(strict_types=1);

/**
 * ====================================================================
 * TOP GOL - Punto de Entrada Principal (Front Controller)
 * ====================================================================
 * Recibe todas las peticiones HTTP, inicializa el entorno de sesiones,
 * carga la configuración, registra el autoloader y ejecuta el enrutador.
 */

// 1. Configuración de seguridad para sesiones antes de iniciarla
ini_set('session.cookie_httponly', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_samesite', 'Lax');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 2. Cargar configuración y constantes
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.php';

// 3. Cargar funciones auxiliares (Helpers)
require_once APP_PATH . DIRECTORY_SEPARATOR . 'Helpers' . DIRECTORY_SEPARATOR . 'helpers.php';

// 4. Autoloader PSR-4 para clases con namespace App\
spl_autoload_register(function (string $clase): void {
    $prefijo = 'App\\';
    $longitudPrefijo = strlen($prefijo);

    if (strncmp($prefijo, $clase, $longitudPrefijo) !== 0) {
        return;
    }

    $claseRelativa = substr($clase, $longitudPrefijo);
    $rutaArchivo = APP_PATH . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, $claseRelativa) . '.php';

    if (file_exists($rutaArchivo)) {
        require_once $rutaArchivo;
    }
});

// 5. Inicializar Enrutador
$router = new App\Core\Router();

// --------------------------------------------------------------------
// DEFINICIÓN DE RUTAS DEL SISTEMA TOP GOL
// --------------------------------------------------------------------

// Página principal y Home
$router->get('/', 'HomeController@index');

// Catálogo y CRUD de Canchas
$router->get('/canchas', 'CanchaController@index');
$router->get('/cancha/crear', 'CanchaController@create', ['admin']);
$router->post('/cancha/guardar', 'CanchaController@store', ['admin']);
$router->get('/cancha/ver/{id}', 'CanchaController@show');
$router->get('/cancha/editar/{id}', 'CanchaController@edit', ['admin']);
$router->post('/cancha/actualizar/{id}', 'CanchaController@update', ['admin']);
$router->get('/cancha/eliminar/{id}', 'CanchaController@delete', ['admin']);
$router->post('/cancha/eliminar/{id}', 'CanchaController@delete', ['admin']);
$router->post('/cancha/estado/{id}', 'CanchaController@toggleEstado', ['admin']);

 // Sistema y CRUD de Reservas
$router->get('/reservas', 'ReservaController@index', ['admin']);
$router->get('/reserva/formulario', 'ReservaController@formulario', ['auth']);
$router->get('/reserva/formulario/{id_cancha}', 'ReservaController@formulario', ['auth']);
$router->get('/reserva/crear', 'ReservaController@create', ['auth']);
$router->get('/reserva/crear/{id_cancha}', 'ReservaController@create', ['auth']);
$router->post('/reserva/guardar', 'ReservaController@store', ['auth']);
$router->get('/reserva/cancelar/{id}', 'ReservaController@cancel', ['auth']);  // por GET ya no cancela: avisa y redirige
$router->post('/reserva/cancelar/{id}', 'ReservaController@cancel', ['auth']);
$router->post('/reserva/estado/{id}', 'ReservaController@updateStatus', ['admin']);
$router->get('/mis-reservas', 'ReservaController@misReservas', ['auth']);
$router->get('/mis-reservas/{id}', 'ReservaController@detalle', ['auth']);

// Panel Administrador - Reservas
$router->get('/admin/reservas', 'ReservaController@adminPanel', ['admin']);
$router->get('/admin/calendario', 'ReservaController@calendario', ['admin']);
$router->get('/admin/reserva/editar/{id}', 'ReservaController@adminEdit', ['admin']);
$router->post('/admin/reserva/actualizar/{id}', 'ReservaController@adminUpdate', ['admin']);
$router->post('/admin/reserva/asistencia/{id}', 'ReservaController@registrarAsistencia', ['admin']);
$router->post('/admin/reserva/reprogramar/{id}', 'ReservaController@reprogramar', ['admin']);
$router->post('/admin/reserva/contacto/{id}', 'ReservaController@registrarContacto', ['admin']);
$router->post('/reserva/pago/{id}', 'ReservaController@updatePayment', ['admin']);

// Panel Administrador - Pagos, Saldos y Caja (Fase 2D)
$router->get('/admin/pagos', 'PagoController@index', ['admin']);
$router->get('/admin/caja', 'PagoController@caja', ['admin']);
$router->post('/admin/pago/registrar', 'PagoController@registrarCobro', ['admin']);
$router->post('/admin/pago/verificar/{id}', 'PagoController@verificar', ['admin']);
$router->post('/admin/pago/rechazar/{id}', 'PagoController@rechazar', ['admin']);
$router->post('/admin/pago/anular/{id}', 'PagoController@anular', ['admin']);
$router->post('/admin/ventas/anular/{id}', 'VentaController@anular', ['admin']);

// Panel Administrador - Productos (Catálogo)
$router->get('/admin/productos', 'ProductoController@index', ['admin']);
$router->get('/admin/productos/crear', 'ProductoController@create', ['admin']);
$router->post('/admin/productos/guardar', 'ProductoController@store', ['admin']);
$router->get('/admin/productos/editar/{id}', 'ProductoController@edit', ['admin']);
$router->post('/admin/productos/actualizar/{id}', 'ProductoController@update', ['admin']);
$router->post('/admin/productos/eliminar/{id}', 'ProductoController@delete', ['admin']);
$router->get('/admin/productos/eliminar/{id}', 'ProductoController@delete', ['admin']);
$router->post('/admin/productos/descontinuar/{id}', 'ProductoController@descontinuar', ['admin']);
$router->post('/admin/productos/stock/{id}', 'ProductoController@ajustarStock', ['admin']);

// Panel Administrador - Categorías Dinámicas (Fase 2E)
$router->get('/admin/categorias', 'CategoriaController@index', ['admin']);
$router->post('/admin/categorias/guardar', 'CategoriaController@store', ['admin']);
$router->post('/admin/categorias/actualizar/{id}', 'CategoriaController@update', ['admin']);
$router->post('/admin/categorias/toggle/{id}', 'CategoriaController@toggle', ['admin']);
$router->post('/admin/categorias/eliminar/{id}', 'CategoriaController@delete', ['admin']);
$router->get('/admin/categorias/eliminar/{id}', 'CategoriaController@delete', ['admin']);

// Panel Administrador - Inventario y Kardex (Fase 2E)
$router->get('/admin/inventario', 'ProductoController@inventario', ['admin']);

// Panel Administrador - Ventas y POS Mostrador (Fase 2E)
$router->get('/admin/ventas', 'VentaController@index', ['admin']);
$router->get('/admin/ventas/pos', 'VentaController@pos', ['admin']);
$router->post('/admin/ventas/guardar', 'VentaController@store', ['admin']);
$router->get('/admin/ventas/detalle/{id}', 'VentaController@detalle', ['admin']);

// Notificaciones tiempo real (SSE - push ligero, alternativa a WebSockets)
$router->get('/api/notificaciones', 'NotificacionController@listar', ['admin']);
$router->get('/api/notificaciones/stream', 'NotificacionController@stream', ['admin']);
$router->post('/api/notificaciones/{id}/leer', 'NotificacionController@leer', ['admin']);
$router->post('/api/notificaciones/leer-todas', 'NotificacionController@leerTodas', ['admin']);

// API de Disponibilidad (AJAX)
$router->get('/api/cancha/disponibilidad', 'ReservaController@checkAvailability');

// Panel Administrativo y Usuarios
$router->get('/admin/dashboard', 'UsuarioController@dashboard', ['admin']);
$router->get('/admin/usuarios', 'UsuarioController@index', ['admin']);
$router->post('/admin/usuarios/estado/{id}', 'UsuarioController@cambiarEstado', ['admin']);
$router->get('/admin/auditoria', 'AuditoriaController@index', ['admin']);
$router->get('/admin/auditoria/exportar', 'AuditoriaController@exportar', ['admin']);
// RF20: bitácora de correos enviados al cliente y reintentos
$router->get('/admin/correos', 'CorreoController@index', ['admin']);
$router->post('/admin/correos/reintentar-fallidos', 'CorreoController@reintentarFallidos', ['admin']);
$router->post('/admin/correos/reintentar/{id}', 'CorreoController@reintentar', ['admin']);
$router->get('/admin/reportes', 'ReporteController@index', ['admin']);
$router->get('/admin/reportes/exportar', 'ReporteController@exportar', ['admin']);

// Eventos - página informativa (pública) y reservas de eventos
$router->get('/eventos', 'ReservaController@eventosInfo');
$router->get('/evento', 'ReservaController@eventoCreate', ['auth']);
$router->get('/evento/crear', 'ReservaController@eventoCreate', ['auth']);
$router->post('/evento/guardar', 'ReservaController@eventoStore', ['auth']);

// Cumpleaños y Espacios (Fase 2B)
$router->get('/cumpleanos/solicitar', 'EspacioController@solicitar', ['auth']);
$router->post('/cumpleanos/guardar', 'EspacioController@storeSolicitud', ['auth']);
$router->get('/mis-solicitudes', 'EspacioController@misSolicitudes', ['auth']);
$router->get('/admin/espacios', 'EspacioController@adminIndex', ['admin']);
$router->post('/admin/espacios/estado/{id}', 'EspacioController@updateStatus', ['admin']);

// Contacto (público y bandeja administrativa)
$router->get('/contacto', 'ContactoController@index');
$router->post('/contacto/enviar', 'ContactoController@enviar');
$router->get('/admin/contactos', 'ContactoController@adminIndex', ['admin']);
$router->post('/admin/contactos/atender/{id}', 'ContactoController@atender', ['admin']);

// Perfil de usuario (admin y clientes)
$router->get('/perfil', 'UsuarioController@perfil', ['auth']);
$router->post('/perfil/actualizar', 'UsuarioController@updatePerfil', ['auth']);
$router->post('/perfil/password', 'UsuarioController@updatePassword', ['auth']);

// Autenticación de Usuarios
$router->get('/login', 'AuthController@showLogin', ['guest']);
$router->post('/login', 'AuthController@login', ['guest']);
$router->get('/register', 'AuthController@showRegister', ['guest']);
$router->post('/register', 'AuthController@register', ['guest']);
$router->get('/logout', 'AuthController@logout', ['auth']);

// Recuperación de contraseña mediante correo electrónico (RF25)
$router->get('/forgot-password', 'AuthController@showForgotPassword', ['guest']);
$router->post('/forgot-password', 'AuthController@sendResetLink', ['guest']);
$router->get('/reset-password/{token}', 'AuthController@showResetPassword', ['guest']);
$router->post('/reset-password', 'AuthController@resetPassword', ['guest']);

// Google OAuth
$router->get('/auth/google', 'AuthController@googleLogin', ['guest']);
$router->get('/auth/google/callback', 'AuthController@googleCallback', ['guest']);

// 6. Despachar la petición entrante
$router->dispatch();