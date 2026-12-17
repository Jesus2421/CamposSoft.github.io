<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| CamposSoft - Contact API
|--------------------------------------------------------------------------
| PHP 8.3 | MySQL 8.0 | PDO
| Receives and stores contact messages.
|--------------------------------------------------------------------------
*/

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

/*
|--------------------------------------------------------------------------
| Response handler
|--------------------------------------------------------------------------
*/

function respond(int $status, string $message): never
{
    http_response_code($status);

    echo json_encode(
        [
            'success' => $status >= 200 && $status < 300,
            'message' => $message
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

/*
|--------------------------------------------------------------------------
| Request validation
|--------------------------------------------------------------------------
*/

// Only POST requests are accepted.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, 'Método no permitido.');
}

// Accept JSON and standard HTML form submissions.
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$mediaType = strtolower(trim(explode(';', $contentType, 2)[0]));

if (
    $mediaType !== 'application/json' &&
    $mediaType !== 'application/x-www-form-urlencoded'
) {
    respond(415, 'Formato de solicitud no válido.');
}

// Limit request size to 16 KB.
$contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);

if ($contentLength > 16384) {
    respond(413, 'El mensaje supera el tamaño permitido.');
}

/*
|--------------------------------------------------------------------------
| Read request body
|--------------------------------------------------------------------------
*/

if ($mediaType === 'application/json') {
    $rawInput = file_get_contents('php://input');

    if ($rawInput === false || $rawInput === '') {
        respond(400, 'No se han recibido datos.');
    }

    $data = json_decode($rawInput, true);

    if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
        respond(400, 'Los datos enviados no son válidos.');
    }
} else {
    $data = $_POST;
}

/*
|--------------------------------------------------------------------------
| Anti-spam: Honeypot
|--------------------------------------------------------------------------
| The frontend must include an empty field named "website".
| Humans should leave it empty. Bots often fill it automatically.
|--------------------------------------------------------------------------
*/

$website = $data['website'] ?? '';

if (!is_string($website)) {
    respond(400, 'Solicitud no válida.');
}

if (trim($website) !== '') {
    // Pretend the submission was successful.
    respond(200, 'Mensaje recibido correctamente.');
}

/*
|--------------------------------------------------------------------------
| Extract and validate field types
|--------------------------------------------------------------------------
*/

$nombre  = $data['nombre'] ?? '';
$email   = $data['email'] ?? '';
$asunto  = $data['asunto'] ?? '';
$mensaje = $data['mensaje'] ?? '';

if (
    !is_string($nombre) ||
    !is_string($email) ||
    !is_string($asunto) ||
    !is_string($mensaje)
) {
    respond(400, 'Los campos enviados no son válidos.');
}

/*
|--------------------------------------------------------------------------
| Sanitize fields
|--------------------------------------------------------------------------
*/

$nombre  = trim($nombre);
$email   = trim($email);
$asunto  = trim($asunto);
$mensaje = trim($mensaje);

/*
|--------------------------------------------------------------------------
| Validate field lengths
|--------------------------------------------------------------------------
*/

if (
    mb_strlen($nombre) < 2 ||
    mb_strlen($nombre) > 120
) {
    respond(422, 'El nombre debe tener entre 2 y 120 caracteres.');
}

if (
    mb_strlen($email) > 254 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL)
) {
    respond(422, 'Introduce una dirección de correo válida.');
}

if (
    mb_strlen($asunto) < 2 ||
    mb_strlen($asunto) > 180
) {
    respond(422, 'El asunto debe tener entre 2 y 180 caracteres.');
}

if (
    mb_strlen($mensaje) < 10 ||
    mb_strlen($mensaje) > 5000
) {
    respond(422, 'El mensaje debe tener entre 10 y 5000 caracteres.');
}

/*
|--------------------------------------------------------------------------
| Database connection
|--------------------------------------------------------------------------
*/

try {

    require_once '/etc/campossoft/database.php';

    /** @var PDO $pdo Defined by database.php. */

    /*
    |--------------------------------------------------------------------------
    | Insert contact message
    |--------------------------------------------------------------------------
    */

    $sql = "
        INSERT INTO messages
        (nombre, email, asunto, mensaje)
        VALUES
        (:nombre, :email, :asunto, :mensaje)
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':nombre'  => $nombre,
        ':email'   => $email,
        ':asunto'  => $asunto,
        ':mensaje' => $mensaje
    ]);

} catch (Throwable $e) {

    // Internal details stay in the server logs.
    error_log('CamposSoft Contact API: ' . $e->getMessage());

    respond(500, 'No ha sido posible procesar tu mensaje. Inténtalo más tarde.');
}

/*
|--------------------------------------------------------------------------
| Send email notification
|--------------------------------------------------------------------------
*/

try {
    require_once '/var/www/CamposSoft/vendor/autoload.php';

    $mailConfig = require '/etc/campossoft/mail.php';

    if (!is_array($mailConfig)) {
        throw new RuntimeException('SMTP configuration must return an array.');
    }

    $smtpUsername = $mailConfig['username'] ?? null;
    $smtpPassword = $mailConfig['password'] ?? null;
    $recipient = $mailConfig['to_address'] ?? null;

    if (
        !is_string($smtpUsername) ||
        !filter_var($smtpUsername, FILTER_VALIDATE_EMAIL) ||
        !is_string($smtpPassword) ||
        trim($smtpPassword) === '' ||
        !is_string($recipient) ||
        !filter_var($recipient, FILTER_VALIDATE_EMAIL)
    ) {
        throw new RuntimeException('SMTP configuration is incomplete or invalid.');
    }

    $mailerClass = '\\PHPMailer\\PHPMailer\\PHPMailer';
    $mail = new $mailerClass(true);
    $mail->isSMTP();
    $mail->Host = 'smtp.gmail.com';
    $mail->SMTPAuth = true;
    $mail->Username = $smtpUsername;
    $mail->Password = $smtpPassword;
    $mail->SMTPSecure = 'tls';
    $mail->Port = 587;
    $mail->Timeout = 10;
    $mail->CharSet = 'UTF-8';

    $mail->setFrom($smtpUsername, 'CamposSoft - Contacto');
    $mail->addAddress($recipient);
    $mail->addReplyTo($email, $nombre);
    $mail->isHTML(false);
    $mail->Subject = 'Nuevo mensaje desde el portafolio: ' .
        preg_replace('/[\r\n]+/', ' ', $asunto);
    $mail->Body = implode("\n", [
        'Nombre: ' . $nombre,
        'Email: ' . $email,
        'Asunto: ' . $asunto,
        '',
        $mensaje
    ]);

    $mail->send();

    respond(201, 'Tu mensaje ha sido enviado correctamente.');
} catch (Throwable $e) {
    error_log(
        'CamposSoft Contact API email notification failed after message was saved: ' .
        $e->getMessage()
    );

    respond(
        201,
        'Tu mensaje se guardó correctamente, pero no se pudo enviar la notificación por correo.'
    );
}

