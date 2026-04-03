<?php
/**
 * PHICrypto — AES-256-GCM field-level encryption for sensitive database columns.
 *
 * Wraps StorageCrypto for VARCHAR storage: encrypted value is base64-encoded
 * so it can be stored safely in any text column.
 *
 * Protected columns: patient_profiles.ssn, patient_guarantors.ssn,
 *                    patient_insurance.ssn
 *
 * HIPAA §164.312(a)(2)(iv) — encryption of ePHI at rest
 * HITECH §13401            — security requirements for business associates
 *
 * Key: reuses FILE_ENC_KEY / storage/.keyfile (same as StorageCrypto).
 */
class PHICrypto
{
    /** Prefix applied to every encrypted value to distinguish from plaintext. */
    private const PREFIX = 'phi:';

    /**
     * Encrypt a plaintext PHI value for database storage.
     * Returns null if $value is null or empty string.
     */
    public static function encrypt(?string $value): ?string
    {
        if ($value === null || $value === '') return $value;

        $binary  = StorageCrypto::encrypt($value);
        return self::PREFIX . base64_encode($binary);
    }

    /**
     * Decrypt a value previously encrypted with encrypt().
     * Returns the original value unchanged if it was not encrypted (legacy plaintext).
     * Returns null for null input.
     */
    public static function decrypt(?string $value): ?string
    {
        if ($value === null || $value === '') return $value;

        // Not encrypted by this system (legacy plaintext) — return as-is
        if (!str_starts_with($value, self::PREFIX)) return $value;

        $binary = base64_decode(substr($value, strlen(self::PREFIX)), true);
        if ($binary === false) return $value; // corrupted — return raw

        $plain = StorageCrypto::decrypt($binary);
        return $plain === false ? $value : $plain;
    }

    /**
     * True if the given string was encrypted with encrypt().
     */
    public static function isEncrypted(?string $value): bool
    {
        return $value !== null && str_starts_with($value, self::PREFIX);
    }

    /**
     * Encrypt all listed fields in a data array.
     * Keys not present in $fields are left untouched.
     */
    public static function encryptFields(array &$data, array $fields): void
    {
        foreach ($fields as $f) {
            if (array_key_exists($f, $data) && $data[$f] !== null && $data[$f] !== '') {
                $data[$f] = self::encrypt((string)$data[$f]);
            }
        }
    }

    /**
     * Decrypt all listed fields in a data array.
     * Null / empty values are left as-is.
     */
    public static function decryptFields(array &$data, array $fields): void
    {
        foreach ($fields as $f) {
            if (array_key_exists($f, $data)) {
                $data[$f] = self::decrypt($data[$f]);
            }
        }
    }
}
