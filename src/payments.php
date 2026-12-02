<?php
declare(strict_types=1);

interface PaymentGateway
{
    public function charge(array $details, int $amountCentavos): array;
}

final class SimulatedPaymentGateway implements PaymentGateway
{
    public function charge(array $details, int $amountCentavos): array
    {
        $provider = (string)($details['provider'] ?? 'GCash');
        if (!in_array($provider, ['GCash', 'Maya', 'PayPal'], true)) throw new InvalidArgumentException('Choose GCash, Maya, or PayPal.');
        if ($provider !== 'PayPal' && !validate_phone((string)($details['mobile'] ?? ''))) throw new InvalidArgumentException('Enter a valid Philippine mobile number (09XXXXXXXXX).');
        if (($details['otp'] ?? '') !== '123456') {
            return ['status' => 'Failed', 'provider' => $provider, 'reference' => 'SIM-' . strtoupper(bin2hex(random_bytes(5))), 'message' => 'Demo OTP is 123456.'];
        }
        return ['status' => 'Paid', 'provider' => $provider, 'reference' => 'SIM-' . strtoupper(bin2hex(random_bytes(6))), 'message' => 'Sandbox payment approved.'];
    }
}

function create_receipt(PDO $pdo, string $reservationId, string $paymentId, string $receiptStatus): string
{
    $id = new_id($pdo, 'receipt');
    $secret = (string)(getenv('APP_SECRET') ?: '');
    if (strlen($secret) < 32) throw new RuntimeException('APP_SECRET must contain at least 32 characters.');
    $reference = 'BDZ-' . strtoupper(substr(hash_hmac('sha256', $reservationId . bin2hex(random_bytes(16)), $secret), 0, 12));
    $stmt = $pdo->prepare('INSERT INTO receipts (id, reservation_id, payment_id, receipt_number, reference_code, status) VALUES (:id, :reservation, :payment, :number, :reference, :status) ON CONFLICT (reservation_id) DO UPDATE SET payment_id = EXCLUDED.payment_id, status = EXCLUDED.status RETURNING id');
    $stmt->execute(['id' => $id, 'reservation' => $reservationId, 'payment' => $paymentId, 'number' => $id, 'reference' => $reference, 'status' => $receiptStatus]);
    return (string)$stmt->fetchColumn();
}
