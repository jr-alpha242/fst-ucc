<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use FstUcc\Backend\Bootstrap\AppBootstrap;
use FstUcc\Backend\Core\Mail\EmailService;

try {
    // Charger les variables du fichier .env
    AppBootstrap::boot();

    $apiKey = $_ENV['BREVO_API_KEY'] ?? '';
    $senderEmail = $_ENV['BREVO_SENDER_EMAIL'] ?? '';
    $senderName = $_ENV['BREVO_SENDER_NAME'] ?? '';

    if ($apiKey === '' || $senderEmail === '' || $senderName === '') {
        throw new RuntimeException(
            'Configuration Brevo incomplète dans le fichier .env.'
        );
    }

    // Initialiser le service d'envoi
    $emailService = new EmailService(
        $apiKey,
        $senderEmail,
        $senderName
    );

    // Envoyer un e-mail de test
    $result = $emailService->send(
        'jbotandi@gmail.com',
        'Junior Botandi',
        'Test du service e-mail - FST-UCC',
        '<h2>Test réussi</h2>
         <p>Le service e-mail de l’application FST-UCC communique correctement avec Brevo.</p>
         <p>Cet e-mail confirme le fonctionnement de l’intégration.</p>',
        'Test réussi. Le service e-mail de l’application FST-UCC communique correctement avec Brevo.'
    );

    echo "E-mail envoyé avec succès.\n";

    if (isset($result['messageId'])) {
        echo "Identifiant du message : " . $result['messageId'] . "\n";
    }

} catch (Throwable $exception) {
    echo "Échec du test : " . $exception->getMessage() . "\n";
    exit(1);
}
