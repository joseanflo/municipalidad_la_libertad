<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/mail.php';

function contacto_sobre(array $data): array
{
    $config = contacto_mail_config();
    return ['from' => $config['from'], 'to' => $config['to'], 'reply_to' => $data['correo'],
        'reply_name' => $data['nombre'], 'subject' => '[Contacto municipal] ' . $data['asunto'],
        'body' => "Nombre: {$data['nombre']}\nCorreo: {$data['correo']}\n\n{$data['mensaje']}"];
}

/** Preparación de PHPMailer sin conexión, credenciales ni llamada a send(). */
function contacto_preparar_phpmailer(array $data): object
{
    $envelope = contacto_sobre($data);
    $autoload = __DIR__ . '/../vendor/autoload.php';
    if (!is_file($autoload)) throw new RuntimeException('Biblioteca de correo no disponible.');
    require_once $autoload;
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = 'smtp.gmail.com';
    $mail->Port = 587;
    $mail->SMTPAuth = true;
    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Timeout = 10;
    $mail->SMTPDebug = 0;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom($envelope['from'], 'Alcaldía Municipal de La Libertad');
    $mail->addAddress($envelope['to']);
    $mail->addReplyTo($envelope['reply_to'], $envelope['reply_name']);
    $mail->isHTML(false);
    $mail->Subject = $envelope['subject'];
    $mail->Body = $envelope['body'];
    return $mail;
}

function contacto_transporte_simulado(array $envelope): string
{
    contacto_mail_config();
    // Sin conexiones, escritura del contenido ni entrega de correo.
    return 'accepted';
}
