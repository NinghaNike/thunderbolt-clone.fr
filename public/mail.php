<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Load PHPMailer from Composer.
require_once __DIR__ . '/../vendor/autoload.php';


/**
 * Send quotation notification emails. 
 *
 * Notifies the administrator about a new quotation request.
 * (Customer confirmation email has been removed for optimization).
 *
 * @param array $quote Quotation information.
 * @return void
 */
function sendQuoteEmails(array $quote): void
{
    // Prepare and sanitize quotation information.
    $name        = htmlspecialchars($quote['customer_name'], ENT_QUOTES, 'UTF-8');
    $email       = htmlspecialchars($quote['email'], ENT_QUOTES, 'UTF-8');
    $reference   = htmlspecialchars($quote['quote_ref'], ENT_QUOTES, 'UTF-8');
    $freight     = htmlspecialchars($quote['freight_type'] ?? '', ENT_QUOTES, 'UTF-8');
    $origin      = htmlspecialchars($quote['origin_city'] ?? '', ENT_QUOTES, 'UTF-8');
    $destination = htmlspecialchars($quote['destination_city'] ?? '', ENT_QUOTES, 'UTF-8');

    $mail = new PHPMailer(true);
    
    // Bypass SSL verification for local development
    $mail->SMTPOptions = [
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true
        ]
    ];

    // Gmail SMTP configuration.
    $mail->isSMTP();
    $mail->Host       = MAIL_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = MAIL_USERNAME;
    $mail->Password   = MAIL_PASSWORD;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = MAIL_PORT;

    $mail->CharSet = 'UTF-8';
    $mail->setFrom(MAIL_USERNAME, 'Thunderbolt Carriers');
    $mail->isHTML(true);

    // =====================================================
    // 1. NOTIFY THE ADMINISTRATOR
    // =====================================================
    $mail->addAddress(ADMIN_EMAIL);

    $mail->Subject = "Nouvelle Demande de Devis - {$reference}";

    $mail->Body = "
        <h2>Nouvelle Demande de Devis</h2>

        <p>Un client a soumis une nouvelle demande de devis.</p>

        <p><strong>Référence :</strong> {$reference}</p>
        <p><strong>Client :</strong> {$name}</p>
        <p><strong>Email :</strong> {$email}</p>
        <p><strong>Type de Fret :</strong> {$freight}</p>
        <p><strong>Origine :</strong> {$origin}</p>
        <p><strong>Destination :</strong> {$destination}</p>

        <p>Veuillez vous connecter à votre panneau d'administration
        pour consulter cette demande.</p>
    ";

    $mail->AltBody =
        "Nouvelle demande de devis : {$reference}. " .
        "Client : {$name}. Email : {$email}. " .
        "Itinéraire : {$origin} vers {$destination}.";

    $mail->send();

    // =====================================================
    // 2. CUSTOMER EMAIL REMOVED (Optimization applied)
    // The customer will receive their first email only when 
    // the admin sets the price in admin.php.
    // =====================================================

} // END sendQuoteEmails()



/**
 * Send the quotation response to the customer.
 *
 * Sends the quotation price and administrator's message
 * after the administrator submits a quotation.
 *
 * @param array  $quote Quotation information.
 * @param string $price Quoted price.
 * @param string $note  Optional administrator note.
 * @return void
 */
function sendQuoteResponseEmail(
    array $quote,
    string $price,
    string $note = ''
): void {

    $mail = new PHPMailer(true);
    
    $mail->SMTPOptions = [
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true
        ]
    ];

    // Prepare and safely format quotation information.
    $name      = htmlspecialchars($quote['customer_name'], ENT_QUOTES, 'UTF-8');
    $reference = htmlspecialchars($quote['quote_ref'], ENT_QUOTES, 'UTF-8');
    $safePrice = htmlspecialchars($price, ENT_QUOTES, 'UTF-8');

    $safeNote = $note !== ''
        ? nl2br(htmlspecialchars($note, ENT_QUOTES, 'UTF-8'))
        : 'Aucun message supplémentaire n\'a été fourni.';

    // IMPORTANT: Change this URL when you move to production (e.g., https://thunderboltcarriers.com/track.php)
    $trackingUrl = 'http://localhost/thunderbolt-clone/track.php';

    $safeTrackingUrl = htmlspecialchars(
        $trackingUrl,
        ENT_QUOTES,
        'UTF-8'
    );

    // Gmail SMTP configuration.
    $mail->isSMTP();
    $mail->Host       = MAIL_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = MAIL_USERNAME;
    $mail->Password   = MAIL_PASSWORD;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = MAIL_PORT;

    $mail->CharSet = 'UTF-8';
    $mail->setFrom(MAIL_USERNAME, 'Thunderbolt Carriers');

    // Customer email address.
    $mail->addAddress($quote['email'], $quote['customer_name']);

    $mail->isHTML(true);
    $mail->Subject = "Votre Devis Est Prêt - {$reference}";

    // Professional quotation email template.
    $mail->Body = "
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Votre Devis Est Prêt</title>
    </head>

    <body style='margin:0; padding:0; background-color:#f3f5f8;
                 font-family:Arial, Helvetica, sans-serif; color:#333;'>

        <table width='100%' cellpadding='0' cellspacing='0'
               style='padding:35px 12px;'>
            <tr>
                <td align='center'>

                    <table width='600' cellpadding='0' cellspacing='0'
                           style='max-width:600px; width:100%;
                                  background:#ffffff; border-radius:8px;
                                  overflow:hidden;'>

                        <!-- Company header -->
                        <tr>
                            <td style='background:#172b4d; padding:30px 35px;
                                       color:#ffffff;'>

                                <h1 style='margin:0; font-size:23px;
                                           letter-spacing:1px;'>
                                    THUNDERBOLT CARRIERS
                                </h1>

                                <p style='margin:8px 0 0; font-size:11px;
                                          color:#d5deeb; letter-spacing:2px;'>
                                    LOGISTIQUE · EXPÉDITION · LIVRAISON
                                </p>

                            </td>
                        </tr>

                        <!-- Main content -->
                        <tr>
                            <td style='padding:35px;'>

                                <h2 style='margin:0 0 18px; color:#172b4d;
                                           font-size:24px;'>
                                    Votre devis est prêt !
                                </h2>

                                <p style='font-size:15px; line-height:1.7;'>
                                    Bonjour <strong>{$name}</strong>,
                                </p>

                                <p style='font-size:14px; line-height:1.8;
                                          color:#555;'>
                                    Merci d'avoir choisi Thunderbolt Carriers.
                                    Notre équipe a examiné votre demande de devis.
                                    Veuillez trouver ci-dessous les détails de votre devis.
                                </p>

                                <!-- Quotation summary -->
                                <table width='100%' cellpadding='12'
                                       cellspacing='0'
                                       style='background:#f5f7fa;
                                              border:1px solid #e5e9ef;
                                              border-radius:6px;
                                              margin:25px 0;'>

                                    <tr>
                                        <td colspan='2'
                                            style='font-size:13px;
                                                   font-weight:bold;
                                                   color:#172b4d;
                                                   border-bottom:1px solid #e1e6ed;'>
                                            RÉCAPITULATIF DU DEVIS
                                        </td>
                                    </tr>

                                    <tr>
                                        <td style='font-size:13px; color:#666;'>
                                            Numéro de Référence
                                        </td>
                                        <td align='right'
                                            style='font-size:13px;
                                                   font-weight:bold;'>
                                            {$reference}
                                        </td>
                                    </tr>

                                    <tr>
                                        <td style='font-size:13px; color:#666;'>
                                            Prix Devisé
                                        </td>
                                        <td align='right'
                                            style='font-size:19px;
                                                   font-weight:bold;
                                                   color:#172b4d;'>
                                            {$safePrice}
                                        </td>
                                    </tr>

                                </table>

                                <!-- Admin message -->
                                <h3 style='font-size:15px; color:#172b4d;'>
                                    Message de notre équipe
                                </h3>

                                <div style='background:#f8f9fb;
                                            border-left:3px solid #ffcc00;
                                            padding:15px;
                                            font-size:13px;
                                            line-height:1.8;
                                            color:#555;'>
                                    {$safeNote}
                                </div>

                                <!-- NEXT STEPS: PAYMENT PROCESS -->
                                <div style='margin-top:30px; padding:20px; background-color:#fff8e1; border:1px solid #ffe082; border-radius:6px;'>
                                    <h3 style='margin-top:0; color:#172b4d; font-size:16px;'>
                                        Prochaine étape : Paiement
                                    </h3>
                                    <p style='font-size:14px; line-height:1.7; color:#333; margin-bottom:10px;'>
                                        Pour accepter ce devis et procéder au paiement, veuillez simplement 
                                        <strong>répondre à cet email</strong> ou nous contacter.
                                    </p>
                                    <p style='font-size:14px; line-height:1.7; color:#333; margin-bottom:0;'>
                                        Notre administrateur vous enverra les détails de paiement. 
                                        Dès que votre paiement est confirmé, vous recevrez un <strong>second email</strong> 
                                        contenant votre <strong>Numéro de Suivi (Track ID)</strong>.
                                    </p>
                                </div>

                                <!-- Tracking button -->
                                <table width='100%' cellpadding='0'
                                       cellspacing='0'
                                       style='margin:30px 0;'>
                                    <tr>
                                        <td align='center'>

                                            <a href='{$safeTrackingUrl}'
                                               style='display:inline-block;
                                                      background:#ffcc00;
                                                      color:#172b4d;
                                                      padding:15px 28px;
                                                      text-decoration:none;
                                                      font-weight:bold;
                                                      font-size:14px;
                                                      border-radius:4px;'>
                                                VOIR VOTRE DEVIS EN LIGNE
                                            </a>

                                        </td>
                                    </tr>
                                </table>

                                <p style='font-size:14px; line-height:1.7;
                                          color:#555; margin-top:30px;'>
                                    Nous vous remercions de votre confiance en nos services.
                                </p>

                                <p style='font-size:14px; line-height:1.7;'>
                                    Cordialement,<br>
                                    <strong style='color:#172b4d;'>
                                        L'Équipe Thunderbolt Carriers
                                    </strong>
                                </p>

                            </td>
                        </tr>

                        <!-- Footer -->
                        <tr>
                            <td style='background:#172b4d; padding:22px 30px;
                                       text-align:center; color:#d5deeb;'>

                                <p style='margin:0; font-size:12px;'>
                                    Thunderbolt Carriers
                                </p>

                                <p style='margin:8px 0 0; font-size:11px;'>
                                    Logistique fiable. Livrée en toute confiance.
                                </p>

                            </td>
                        </tr>

                    </table>

                </td>
            </tr>
        </table>

    </body>
    </html>
    ";

    // Plain-text alternative for email clients.
    $mail->AltBody =
        "Bonjour {$quote['customer_name']},\n\n" .
        "Votre devis est prêt.\n" .
        "Référence : {$quote['quote_ref']}\n" .
        "Prix devisé : {$price}\n\n" .
        "Message de notre équipe :\n{$note}\n\n" .
        "PROCHAINE ÉTAPE : Paiement\n" .
        "Pour accepter ce devis et procéder au paiement, veuillez répondre à cet email. " .
        "Notre administrateur vous enverra les détails de paiement. " .
        "Dès que votre paiement est confirmé, vous recevrez un second email avec votre Numéro de Suivi (Track ID).\n\n" .
        "Voir votre devis en ligne : {$trackingUrl}\n\n" .
        "Cordialement,\nL'Équipe Thunderbolt Carriers";

    $mail->send();

} // END sendQuoteResponseEmail()

/**
 * Send a contact form message to the administrator.
 *
 * @param array $contact Contact form information.
 * @return void
 */function sendContactMessage(array $contact): void
{
    $mail = new PHPMailer(true);

    // 👇 THIS IS THE CRUCIAL SSL FIX FOR LOCALHOST/XAMPP 👇
    $mail->SMTPOptions = [
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true
        ]
    ];
    // 👆 END OF SSL FIX 👆

    // Prepare and safely format visitor information.
    $name = htmlspecialchars($contact['name'], ENT_QUOTES, 'UTF-8');
    $email = htmlspecialchars($contact['email'], ENT_QUOTES, 'UTF-8');
    $phone = htmlspecialchars($contact['phone'] ?? '', ENT_QUOTES, 'UTF-8');

    $message = nl2br(
        htmlspecialchars($contact['message'], ENT_QUOTES, 'UTF-8')
    );

    // SMTP configuration.
    $mail->isSMTP();
    $mail->Host       = MAIL_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = MAIL_USERNAME;
    $mail->Password   = MAIL_PASSWORD;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = MAIL_PORT;

    $mail->CharSet = 'UTF-8';
    $mail->setFrom(MAIL_USERNAME, 'Thunderbolt Carriers');

    // Send the message to the administrator.
    $mail->addAddress(ADMIN_EMAIL);

    // Allow the administrator to reply directly to the visitor.
    $mail->addReplyTo($contact['email'], $contact['name']);

    $mail->isHTML(true);
    $mail->Subject = 'Nouveau Message de Contact - Thunderbolt Carriers';

    // Contact message email template.
    $mail->Body = "
        <div style='font-family:Arial,sans-serif;background:#f3f5f8;padding:30px;'>
            <div style='max-width:600px;margin:auto;background:#fff;border-radius:8px;overflow:hidden;'>

                <div style='background:#172b4d;padding:25px 30px;color:#fff;'>
                    <h2 style='margin:0;color:#ffcc00;'>
                        THUNDERBOLT CARRIERS
                    </h2>
                    <p style='margin-bottom:0;'>Nouveau Message de Contact</p>
                </div>

                <div style='padding:30px;'>
                    <h3 style='color:#172b4d;'>Informations du Visiteur</h3>

                    <p><strong>Nom :</strong> {$name}</p>
                    <p><strong>Email :</strong> {$email}</p>
                    <p><strong>Téléphone :</strong> {$phone}</p>

                    <hr style='border:0;border-top:1px solid #eee;margin:25px 0;'>

                    <h3 style='color:#172b4d;'>Message</h3>

                    <div style='background:#f8f9fb;padding:18px;border-left:4px solid #ffcc00;line-height:1.7;color:#555;'>
                        {$message}
                    </div>
                </div>

                <div style='background:#172b4d;padding:18px;text-align:center;color:#fff;font-size:12px;'>
                    Soumis via la Page de Contact de Thunderbolt Carriers.
                </div>

            </div>
        </div>
    ";

    // Plain-text alternative.
    $mail->AltBody =
        "Nouveau Message de Contact\n\n" .
        "Nom : {$contact['name']}\n" .
        "Email : {$contact['email']}\n" .
        "Téléphone : {$contact['phone']}\n\n" .
        "Message :\n{$contact['message']}";

    $mail->send();
}


/**
 * Send shipment confirmation email to the customer.
 *
 * @param array $consignment Shipment and customer information.
 * @return void
 */
function sendShipmentConfirmationEmail(array $consignment): void
{
    $mail = new PHPMailer(true);

    // 👇 SSL BYPASS FOR LOCALHOST/XAMPP (added for consistency with other functions)
    $mail->SMTPOptions = [
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true
        ]
    ];

    // Safely prepare shipment information.
    $name = htmlspecialchars(
        $consignment['customer_name'],
        ENT_QUOTES,
        'UTF-8'
    );

    $email = $consignment['email'];

    $reference = htmlspecialchars(
        $consignment['quote_ref'],
        ENT_QUOTES,
        'UTF-8'
    );

    $tracking = htmlspecialchars(
        $consignment['tracking_number'],
        ENT_QUOTES,
        'UTF-8'
    );

    $origin = htmlspecialchars(
        $consignment['origin'],
        ENT_QUOTES,
        'UTF-8'
    );

    $destination = htmlspecialchars(
        $consignment['destination'],
        ENT_QUOTES,
        'UTF-8'
    );

    // IMPORTANT : Remplacez cette URL par celle de votre site en production.
    $trackingUrl = 'http://localhost/thunderbolt-clone/track.php';

    // SMTP configuration.
    $mail->isSMTP();
    $mail->Host       = MAIL_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = MAIL_USERNAME;
    $mail->Password   = MAIL_PASSWORD;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = MAIL_PORT;

    $mail->CharSet = 'UTF-8';
    $mail->setFrom(MAIL_USERNAME, 'Thunderbolt Carriers');

    // Send to the customer.
    $mail->addAddress($email, $consignment['customer_name']);

    $mail->isHTML(true);
    $mail->Subject = "Expédition Confirmée - {$tracking}";

    // HTML email.
    $mail->Body = "
    <!DOCTYPE html>
    <html>
    <body style='margin:0;padding:25px;background:#f3f5f8;
                 font-family:Arial,sans-serif;color:#333;'>

        <div style='max-width:600px;margin:auto;background:#fff;
                    border-radius:8px;overflow:hidden;'>

            <div style='background:#172b4d;padding:30px;color:#fff;'>
                <h2 style='margin:0;color:#ffcc00;'>
                    THUNDERBOLT CARRIERS
                </h2>
                <p>Confirmation d'Expédition</p>
            </div>

            <div style='padding:30px;'>

                <h2 style='color:#172b4d;'>
                    Votre expédition est confirmée !
                </h2>

                <p>Bonjour <strong>{$name}</strong>,</p>

                <p>
                    Votre expédition a bien été confirmée.
                    Vous pouvez désormais utiliser le numéro de suivi
                    ci-dessous pour suivre son évolution.
                </p>

                <div style='background:#f5f7fa;padding:22px;
                            text-align:center;border-radius:6px;'>

                    <p style='margin:0;color:#666;font-size:13px;'>
                        VOTRE NUMÉRO DE SUIVI
                    </p>

                    <h1 style='color:#172b4d;letter-spacing:2px;'>
                        {$tracking}
                    </h1>

                </div>

                <p><strong>Référence du Devis :</strong> {$reference}</p>
                <p><strong>Origine :</strong> {$origin}</p>
                <p><strong>Destination :</strong> {$destination}</p>

                <div style='text-align:center;margin:30px 0;'>
                    <a href='{$trackingUrl}'
                       style='background:#ffcc00;color:#172b4d;
                              padding:15px 25px;text-decoration:none;
                              font-weight:bold;border-radius:4px;'>
                        SUIVRE VOTRE EXPÉDITION
                    </a>
                </div>

                <p>
                    Merci d'avoir choisi Thunderbolt Carriers.
                </p>

                <p>
                    Cordialement,<br>
                    <strong>L'Équipe Thunderbolt Carriers</strong>
                </p>

            </div>

            <div style='background:#172b4d;padding:20px;
                        text-align:center;color:#fff;font-size:12px;'>
                Logistique fiable. Livrée en toute confiance.
            </div>

        </div>

    </body>
    </html>
    ";

    // Plain-text alternative.
    $mail->AltBody =
        "Bonjour {$consignment['customer_name']},\n\n" .
        "Votre expédition a été confirmée.\n\n" .
        "Référence du Devis : {$consignment['quote_ref']}\n" .
        "Numéro de Suivi : {$consignment['tracking_number']}\n" .
        "Origine : {$consignment['origin']}\n" .
        "Destination : {$consignment['destination']}\n\n" .
        "Suivre votre expédition : {$trackingUrl}\n\n" .
        "Cordialement,\nL'Équipe Thunderbolt Carriers";

    $mail->send();
}
