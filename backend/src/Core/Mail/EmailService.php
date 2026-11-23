<?php

declare(strict_types=1);

namespace FstUcc\Backend\Core\Mail;

use InvalidArgumentException;
use RuntimeException;

class EmailService
{
    private const API_URL = 'https://api.brevo.com/v3/smtp/email';

    private string $provider;
    private string $mailpitUrl;

    public function __construct(
        private string $apiKey,
        private string $senderEmail,
        private string $senderName,
        string $provider = 'brevo',
        string $mailpitUrl = 'http://127.0.0.1:8025'
    ) {
        $this->provider = strtolower(trim($provider));
        $this->mailpitUrl = rtrim(trim($mailpitUrl), '/');

        if (!in_array($this->provider, ['brevo', 'mailpit'], true)) {
            throw new InvalidArgumentException(
                'Le fournisseur e-mail configuré est invalide.'
            );
        }

        if ($this->provider === 'brevo' && trim($this->apiKey) === '') {
            throw new InvalidArgumentException(
                'La clé API Brevo est obligatoire.'
            );
        }

        if ($this->provider === 'mailpit') {
            $parts = parse_url($this->mailpitUrl);
            $host = strtolower((string) ($parts['host'] ?? ''));
            if (
                strtolower((string) ($_ENV['APP_ENV'] ?? '')) !== 'local'
                || !in_array($host, ['localhost', '127.0.0.1', '::1'], true)
                || ($parts['scheme'] ?? '') !== 'http'
            ) {
                throw new InvalidArgumentException(
                    'Mailpit est autorisé uniquement sur une adresse HTTP locale en environnement local.'
                );
            }
        }

        if (!filter_var($this->senderEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException(
                'L’adresse e-mail de l’expéditeur est invalide.'
            );
        }

        if (trim($this->senderName) === '') {
            throw new InvalidArgumentException(
                'Le nom de l’expéditeur est obligatoire.'
            );
        }
    }

    /**
     * Envoie un e-mail via l'API Brevo.
     */
    public function send(
        string $recipientEmail,
        string $recipientName,
        string $subject,
        string $htmlContent,
        ?string $textContent = null
    ): array {
        if (!filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException(
                'L’adresse e-mail du destinataire est invalide.'
            );
        }

        if (trim($subject) === '' || trim($htmlContent) === '') {
            throw new InvalidArgumentException(
                'Le sujet et le contenu HTML sont obligatoires.'
            );
        }

        $payload = [
            'sender' => [
                'name' => $this->senderName,
                'email' => $this->senderEmail
            ],
            'to' => [
                [
                    'email' => $recipientEmail,
                    'name' => $recipientName
                ]
            ],
            'subject' => $subject,
            'htmlContent' => $htmlContent
        ];

        if ($textContent !== null) {
            $payload['textContent'] = $textContent;
        }

        if ($this->provider === 'mailpit') {
            return $this->sendToMailpit(
                $recipientEmail,
                $recipientName,
                $subject,
                $htmlContent,
                $textContent
            );
        }

        $jsonPayload = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        if ($jsonPayload === false) {
            throw new RuntimeException(
                'Impossible de préparer le contenu de l’e-mail.'
            );
        }

        $curl = curl_init(self::API_URL);

        if ($curl === false) {
            throw new RuntimeException(
                'Impossible d’initialiser la connexion à Brevo.'
            );
        }

        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $jsonPayload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => [
                'accept: application/json',
                'api-key: ' . $this->apiKey,
                'content-type: application/json'
            ]
        ]);

        $response = curl_exec($curl);

        if ($response === false) {
            $curlError = curl_error($curl);

            throw new RuntimeException(
                'Erreur de connexion à Brevo : ' . $curlError
            );
        }

        $httpCode = (int) curl_getinfo(
            $curl,
            CURLINFO_HTTP_CODE
        );

        $responseData = json_decode($response, true);

        if ($httpCode < 200 || $httpCode >= 300) {
            $errorMessage = is_array($responseData)
                ? ($responseData['message'] ?? 'Erreur inconnue')
                : 'Réponse invalide du serveur Brevo.';

            throw new RuntimeException(
                'Erreur Brevo (HTTP ' . $httpCode . ') : '
                . $errorMessage
            );
        }

        if (!is_array($responseData)) {
            throw new RuntimeException(
                'Brevo a répondu avec un format inattendu.'
            );
        }

        return $responseData;
    }

    private function sendToMailpit(
        string $recipientEmail,
        string $recipientName,
        string $subject,
        string $htmlContent,
        ?string $textContent
    ): array {
        $payload = [
            'From' => [
                'Email' => $this->senderEmail,
                'Name' => $this->senderName
            ],
            'To' => [
                ['Email' => $recipientEmail, 'Name' => $recipientName]
            ],
            'Subject' => $subject,
            'HTML' => $htmlContent
        ];
        if ($textContent !== null) {
            $payload['Text'] = $textContent;
        }

        $jsonPayload = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        if ($jsonPayload === false) {
            throw new RuntimeException(
                'Impossible de préparer le contenu de l’e-mail.'
            );
        }

        $curl = curl_init($this->mailpitUrl . '/api/v1/send');
        if ($curl === false) {
            throw new RuntimeException(
                'Impossible de joindre le serveur local de courrier.'
            );
        }

        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $jsonPayload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_HTTPHEADER => ['content-type: application/json']
        ]);
        $response = curl_exec($curl);
        $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $curlError = $response === false ? curl_error($curl) : '';

        if ($response === false) {
            throw new RuntimeException(
                'Le serveur local Mailpit est indisponible : ' . $curlError
            );
        }
        if ($httpCode < 200 || $httpCode >= 300) {
            throw new RuntimeException(
                'Le serveur local Mailpit a refusé le courrier (HTTP '
                . $httpCode . ').'
            );
        }

        return ['provider' => 'mailpit', 'http_status' => $httpCode];
    }
}
