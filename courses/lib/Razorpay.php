<?php
declare(strict_types=1);

/** The three Razorpay calls the shop needs. Amounts are in paise. */
final class Razorpay
{
    public function __construct(
        private string $keyId,
        private string $keySecret,
        private string $base = 'https://api.razorpay.com/v1',
    ) {
    }

    public function createOrder(int $amount, array $notes): array
    {
        return $this->call('POST', '/orders', ['amount' => $amount, 'currency' => 'INR', 'notes' => $notes]);
    }

    /** @return array<int,array> every payment attempt made for an order */
    public function payments(string $orderId): array
    {
        return $this->call('GET', '/orders/' . rawurlencode($orderId) . '/payments')['items'] ?? [];
    }

    public function capture(string $paymentId, int $amount): array
    {
        return $this->call('POST', '/payments/' . rawurlencode($paymentId) . '/capture', ['amount' => $amount, 'currency' => 'INR']);
    }

    private function call(string $method, string $path, ?array $body = null): array
    {
        $ch = curl_init($this->base . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD => $this->keyId . ':' . $this->keySecret,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if ($status < 200 || $status > 299 || !is_array($data)) {
            $why = $data['error']['description'] ?? $error;
            throw new RuntimeException("Razorpay $method $path failed: HTTP $status $why");
        }
        return $data;
    }
}
