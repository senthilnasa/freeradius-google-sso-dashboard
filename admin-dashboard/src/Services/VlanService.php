<?php

namespace App\Services;

use App\Database\Database;

class VlanService
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    /**
     * Get VLAN rules with pagination and filters
     */
    public function getVlanRules(array $filters = [], int $page = 1, int $perPage = 25): array
    {
        $conditions = ['1=1'];
        $params = [];

        // Apply filters
        if (!empty($filters['domain'])) {
            $conditions[] = 'domain LIKE ?';
            $params[] = '%' . $filters['domain'] . '%';
        }

        if (isset($filters['enabled']) && $filters['enabled'] !== null) {
            $conditions[] = 'enabled = ?';
            $params[] = $filters['enabled'] ? 1 : 0;
        }

        $where = implode(' AND ', $conditions);

        // Get total count
        $total = $this->db->fetchColumn(
            "SELECT COUNT(*) FROM vlan_rules WHERE $where",
            $params
        );

        // Calculate pagination
        $totalPages = ceil($total / $perPage);
        $offset = ($page - 1) * $perPage;

        // Get paginated data
        $data = $this->db->fetchAll(
            "SELECT * FROM vlan_rules
             WHERE $where
             ORDER BY priority ASC, domain ASC, `key` ASC
             LIMIT ? OFFSET ?",
            array_merge($params, [$perPage, $offset])
        );

        return [
            'data' => $data,
            'total' => $total,
            'total_pages' => $totalPages,
            'current_page' => $page,
            'per_page' => $perPage
        ];
    }

    /**
     * Get all VLAN rules (no pagination)
     */
    public function getAllVlanRules(): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM vlan_rules ORDER BY priority ASC, domain ASC, `key` ASC"
        );
    }

    /**
     * Get VLAN rule by ID
     */
    public function getVlanRuleById(int $id): ?array
    {
        $result = $this->db->fetchAll(
            "SELECT * FROM vlan_rules WHERE id = ? LIMIT 1",
            [$id]
        );

        return $result[0] ?? null;
    }

    /**
     * Create new VLAN rule
     */
    public function createVlanRule(array $data): int
    {
        // Check for duplicate rule
        $existing = $this->db->fetchAll(
            "SELECT id FROM vlan_rules WHERE domain = ? AND `key` = ? LIMIT 1",
            [$data['domain'], $data['key']]
        );

        if (!empty($existing)) {
            throw new \Exception('A rule with this domain and key already exists');
        }

        $this->db->execute(
            "INSERT INTO vlan_rules (domain, `key`, user_type, vlan_id, priority, description, enabled, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
            [
                $data['domain'],
                $data['key'],
                $data['user_type'],
                $data['vlan_id'],
                $data['priority'] ?? 100,
                $data['description'] ?? null,
                $data['enabled'] ?? true
            ]
        );

        return $this->db->lastInsertId();
    }

    /**
     * Update VLAN rule
     */
    public function updateVlanRule(int $id, array $data): bool
    {
        // Check for duplicate rule (excluding current record)
        $existing = $this->db->fetchAll(
            "SELECT id FROM vlan_rules WHERE domain = ? AND `key` = ? AND id != ? LIMIT 1",
            [$data['domain'], $data['key'], $id]
        );

        if (!empty($existing)) {
            throw new \Exception('A rule with this domain and key already exists');
        }

        $this->db->execute(
            "UPDATE vlan_rules
             SET domain = ?, `key` = ?, user_type = ?, vlan_id = ?, priority = ?, description = ?, enabled = ?, updated_at = NOW()
             WHERE id = ?",
            [
                $data['domain'],
                $data['key'],
                $data['user_type'],
                $data['vlan_id'],
                $data['priority'] ?? 100,
                $data['description'] ?? null,
                $data['enabled'] ?? true,
                $id
            ]
        );

        return true;
    }

    /**
     * Delete VLAN rule
     */
    public function deleteVlanRule(int $id): bool
    {
        $this->db->execute("DELETE FROM vlan_rules WHERE id = ?", [$id]);
        return true;
    }

    /**
     * Toggle VLAN rule enabled status
     */
    public function toggleVlanRule(int $id, bool $enabled): bool
    {
        $this->db->execute(
            "UPDATE vlan_rules SET enabled = ?, updated_at = NOW() WHERE id = ?",
            [$enabled ? 1 : 0, $id]
        );

        return true;
    }

    /**
     * Get unique domains for filtering
     */
    public function getUniqueDomains(): array
    {
        $results = $this->db->fetchAll(
            "SELECT DISTINCT domain FROM vlan_rules ORDER BY domain ASC"
        );

        return array_column($results, 'domain');
    }

    /**
     * Get VLAN statistics
     */
    public function getVlanStatistics(): array
    {
        $stats = [
            'total_rules' => 0,
            'enabled_rules' => 0,
            'disabled_rules' => 0,
            'unique_domains' => 0,
            'unique_vlans' => 0,
            'active_sessions_by_vlan' => []
        ];

        // Total rules
        $stats['total_rules'] = $this->db->fetchColumn(
            "SELECT COUNT(*) FROM vlan_rules"
        );

        // Enabled/disabled count
        $stats['enabled_rules'] = $this->db->fetchColumn(
            "SELECT COUNT(*) FROM vlan_rules WHERE enabled = 1"
        );
        $stats['disabled_rules'] = $stats['total_rules'] - $stats['enabled_rules'];

        // Unique domains
        $stats['unique_domains'] = $this->db->fetchColumn(
            "SELECT COUNT(DISTINCT domain) FROM vlan_rules"
        );

        // Unique VLANs
        $stats['unique_vlans'] = $this->db->fetchColumn(
            "SELECT COUNT(DISTINCT vlan_id) FROM vlan_rules"
        );

        // Active sessions by VLAN
        $sessionsByVlan = $this->db->fetchAll(
            "SELECT vr.vlan_id, vr.user_type, COUNT(s.id) as session_count, COUNT(DISTINCT s.email) as unique_users
             FROM vlan_rules vr
             LEFT JOIN sessions s ON vr.vlan_id = s.vlan_id AND s.is_active = 1 AND s.expires_at > NOW()
             WHERE vr.enabled = 1
             GROUP BY vr.vlan_id, vr.user_type
             ORDER BY session_count DESC"
        );

        $stats['active_sessions_by_vlan'] = $sessionsByVlan;

        // Sessions without VLAN assignment
        $stats['sessions_without_vlan'] = $this->db->fetchColumn(
            "SELECT COUNT(*) FROM sessions WHERE vlan_id IS NULL AND is_active = 1 AND expires_at > NOW()"
        );

        return $stats;
    }

    /**
     * Get VLAN rule for a given email
     */
    public function getVlanRuleForEmail(string $email): ?array
    {
        // Extract domain and username
        if (!str_contains($email, '@')) {
            return null;
        }

        [$username, $domain] = explode('@', $email, 2);

        // Get all rules for this domain, ordered by priority
        $rules = $this->db->fetchAll(
            "SELECT * FROM vlan_rules
             WHERE domain = ? AND enabled = 1
             ORDER BY priority ASC, CHAR_LENGTH(`key`) DESC",
            [$domain]
        );

        // Try to find matching rule based on key (suffix)
        foreach ($rules as $rule) {
            if (empty($rule['key'])) {
                // Empty key is the default fallback for this domain
                continue;
            }

            if (str_contains($username, $rule['key'])) {
                return $rule;
            }
        }

        // If no specific match, return default rule (empty key)
        foreach ($rules as $rule) {
            if (empty($rule['key'])) {
                return $rule;
            }
        }

        // Check for wildcard domain (*)
        $wildcardRules = $this->db->fetchAll(
            "SELECT * FROM vlan_rules
             WHERE domain = '*' AND enabled = 1
             ORDER BY priority ASC
             LIMIT 1"
        );

        return $wildcardRules[0] ?? null;
    }

    /**
     * Test VLAN assignment for an email
     */
    public function testVlanAssignment(string $email): array
    {
        $rule = $this->getVlanRuleForEmail($email);

        return [
            'email' => $email,
            'matched_rule' => $rule,
            'vlan_id' => $rule['vlan_id'] ?? null,
            'user_type' => $rule['user_type'] ?? null,
            'priority' => $rule['priority'] ?? null,
            'description' => $rule['description'] ?? null
        ];
    }
}
