<?php

namespace Tests;

/**
 * Hace en las pruebas lo que hace el dispositivo con WebAuthn: crea una llave EC P-256 y firma retos
 * (authenticatorData + SHA-256(clientDataJSON)) igual que navigator.credentials.get.
 */
trait FirmaWebAuthnDePrueba
{
    protected $llavePrivada;
    protected int $contadorDispositivo = 0;

    protected function crearLlaveDispositivo(): string
    {
        $opciones = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
        // En Windows (XAMPP) openssl necesita su openssl.cnf para crear llaves; verificar no lo necesita
        if (!getenv('OPENSSL_CONF')) {
            foreach ([dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf', 'C:/xampp/php/extras/ssl/openssl.cnf'] as $cnf) {
                if (is_file($cnf)) {
                    $opciones['config'] = $cnf;
                    break;
                }
            }
        }
        $this->llavePrivada = openssl_pkey_new($opciones);
        $pem = openssl_pkey_get_details($this->llavePrivada)['key'];
        $der = base64_decode(preg_replace('/-----[A-Z ]+-----|\s/', '', $pem));
        return $this->b64url($der); // como response.getPublicKey()
    }

    /** Firma un reto; los ajustes permiten simular firmas alteradas o de otro sitio. */
    protected function firmaDispositivo(string $reto, array $ajustes = []): array
    {
        $origen = $ajustes['origen'] ?? 'https://pruebas.siaweb.com.mx';
        $clientDataJSON = json_encode([
            'type' => $ajustes['tipo'] ?? 'webauthn.get',
            'challenge' => $ajustes['challenge'] ?? $reto,
            'origin' => $origen,
            'crossOrigin' => false,
        ], JSON_UNESCAPED_SLASHES);

        $contador = $ajustes['contador'] ?? ++$this->contadorDispositivo;
        $dominio = $ajustes['dominio'] ?? parse_url($origen, PHP_URL_HOST);
        $authenticatorData = hash('sha256', $dominio, true) . chr($ajustes['banderas'] ?? 0x05) . pack('N', $contador);

        openssl_sign($authenticatorData . hash('sha256', $clientDataJSON, true), $firma, $this->llavePrivada, OPENSSL_ALGO_SHA256);
        if (!empty($ajustes['alterar'])) {
            $firma[10] = chr(ord($firma[10]) ^ 0xFF);
        }

        return [
            'reto' => $reto,
            'clientDataJSON' => $this->b64url($clientDataJSON),
            'authenticatorData' => $this->b64url($authenticatorData),
            'firma' => $this->b64url($firma),
        ];
    }

    protected function b64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
