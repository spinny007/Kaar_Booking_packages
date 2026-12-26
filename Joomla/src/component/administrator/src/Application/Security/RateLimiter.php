<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Administrator\Application\Security;

defined('_JEXEC') or die;

use Joomla\Database\DatabaseInterface;

/** Counts requests per minute in the database, so the limit holds across web server processes. */
final class RateLimiter
{
    private const WINDOW = 60;

    public function __construct(private readonly DatabaseInterface $db, private readonly string $secret)
    {
    }

    /**
     * Counts one request.
     *
     * @param string $who For example an address or a user id. Only a keyed hash of it is stored.
     * @return int 0 when the request is allowed, otherwise the seconds to wait
     */
    public function hit(string $who, int $limit, ?int $now = null): int
    {
        $now ??= time();
        $window = intdiv($now, self::WINDOW);
        $bucket = $this->db->quote(hash_hmac('sha256', $who . '|' . $window, $this->secret));

        // One statement, so requests that arrive together are all counted.
        $this->db->setQuery('INSERT INTO #__kaar_rate_limits (bucket, hits, expires_at) VALUES (' . $bucket . ', 1, ' . $this->db->quote(gmdate('Y-m-d H:i:s', ($window + 2) * self::WINDOW)) . ') ON DUPLICATE KEY UPDATE hits = hits + 1')->execute();
        $hits = (int) $this->db->setQuery('SELECT hits FROM #__kaar_rate_limits WHERE bucket = ' . $bucket)->loadResult();

        if ($hits === 1 && random_int(1, 20) === 1) {
            $this->db->setQuery('DELETE FROM #__kaar_rate_limits WHERE expires_at < ' . $this->db->quote(gmdate('Y-m-d H:i:s', $now)) . ' LIMIT 500')->execute();
        }

        return $hits > $limit ? ($window + 1) * self::WINDOW - $now : 0;
    }
}
