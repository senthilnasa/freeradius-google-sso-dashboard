<?php

namespace App\Controllers;

use App\Services\VlanService;

class VlanController extends BaseController
{
    private VlanService $vlanService;

    public function __construct($db, $auth, $config)
    {
        parent::__construct($db, $auth, $config);
        $this->vlanService = new VlanService($db);
    }

    /**
     * Display list of VLAN rules
     */
    public function index(): void
    {
        $this->requirePermission('vlans.view');

        // Get filter parameters
        $domain = $this->getInput('domain', '');
        $enabled = $this->getInput('enabled', 'all');
        $page = max(1, (int)$this->getInput('page', 1));
        $perPage = $this->config['pagination']['per_page'];

        // Get VLAN rules with pagination
        $filters = [
            'domain' => $domain,
            'enabled' => $enabled === 'all' ? null : ($enabled === '1')
        ];

        $result = $this->vlanService->getVlanRules($filters, $page, $perPage);

        // Get unique domains for filter dropdown
        $domains = $this->vlanService->getUniqueDomains();

        // Get statistics
        $stats = $this->vlanService->getVlanStatistics();

        $this->render('vlans/index.twig', [
            'title' => 'VLAN Rules Management',
            'vlans' => $result['data'],
            'pagination' => [
                'current_page' => $page,
                'total_pages' => $result['total_pages'],
                'total_records' => $result['total'],
                'per_page' => $perPage
            ],
            'filters' => [
                'domain' => $domain,
                'enabled' => $enabled
            ],
            'domains' => $domains,
            'stats' => $stats,
            'flash' => $this->getFlashMessages()
        ]);
    }

    /**
     * Show create VLAN rule form
     */
    public function create(): void
    {
        $this->requirePermission('vlans.create');

        $this->render('vlans/create.twig', [
            'title' => 'Create VLAN Rule',
            'flash' => $this->getFlashMessages()
        ]);
    }

    /**
     * Store new VLAN rule
     */
    public function store(): void
    {
        $this->requirePermission('vlans.create');

        // Validate input
        $domain = trim($this->getInput('domain'));
        $key = trim($this->getInput('key', ''));
        $userType = trim($this->getInput('user_type'));
        $vlanId = (int)$this->getInput('vlan_id');
        $priority = (int)$this->getInput('priority', 100);
        $description = trim($this->getInput('description', ''));
        $enabled = (bool)$this->getInput('enabled', true);

        // Validation
        $errors = [];

        if (empty($domain)) {
            $errors[] = 'Domain is required';
        }

        if (empty($userType)) {
            $errors[] = 'User type is required';
        }

        if ($vlanId < 1 || $vlanId > 4094) {
            $errors[] = 'VLAN ID must be between 1 and 4094';
        }

        if ($priority < 1 || $priority > 9999) {
            $errors[] = 'Priority must be between 1 and 9999';
        }

        if (!empty($errors)) {
            $this->flashMessage('error', implode('<br>', $errors));
            $this->redirect('/vlans/create');
        }

        try {
            $id = $this->vlanService->createVlanRule([
                'domain' => $domain,
                'key' => $key,
                'user_type' => $userType,
                'vlan_id' => $vlanId,
                'priority' => $priority,
                'description' => $description,
                'enabled' => $enabled
            ]);

            // Log audit trail
            $this->logAudit('CREATE_VLAN_RULE', 'vlan_rule', $id,
                'Created VLAN rule: ' . $domain . ' (' . $userType . ') -> VLAN ' . $vlanId,
                null,
                [
                    'domain' => $domain,
                    'key' => $key,
                    'user_type' => $userType,
                    'vlan_id' => $vlanId,
                    'priority' => $priority
                ]
            );

            $this->flashMessage('success', 'VLAN rule created successfully');
            $this->redirect('/vlans');
        } catch (\Exception $e) {
            $this->flashMessage('error', 'Failed to create VLAN rule: ' . $e->getMessage());
            $this->redirect('/vlans/create');
        }
    }

    /**
     * Show edit VLAN rule form
     */
    public function edit(int $id): void
    {
        $this->requirePermission('vlans.edit');

        $vlan = $this->vlanService->getVlanRuleById($id);

        if (!$vlan) {
            $this->flashMessage('error', 'VLAN rule not found');
            $this->redirect('/vlans');
        }

        $this->render('vlans/edit.twig', [
            'title' => 'Edit VLAN Rule',
            'vlan' => $vlan,
            'flash' => $this->getFlashMessages()
        ]);
    }

    /**
     * Update VLAN rule
     */
    public function update(int $id): void
    {
        $this->requirePermission('vlans.edit');

        $oldVlan = $this->vlanService->getVlanRuleById($id);

        if (!$oldVlan) {
            $this->flashMessage('error', 'VLAN rule not found');
            $this->redirect('/vlans');
        }

        // Validate input
        $domain = trim($this->getInput('domain'));
        $key = trim($this->getInput('key', ''));
        $userType = trim($this->getInput('user_type'));
        $vlanId = (int)$this->getInput('vlan_id');
        $priority = (int)$this->getInput('priority', 100);
        $description = trim($this->getInput('description', ''));
        $enabled = (bool)$this->getInput('enabled', true);

        // Validation
        $errors = [];

        if (empty($domain)) {
            $errors[] = 'Domain is required';
        }

        if (empty($userType)) {
            $errors[] = 'User type is required';
        }

        if ($vlanId < 1 || $vlanId > 4094) {
            $errors[] = 'VLAN ID must be between 1 and 4094';
        }

        if ($priority < 1 || $priority > 9999) {
            $errors[] = 'Priority must be between 1 and 9999';
        }

        if (!empty($errors)) {
            $this->flashMessage('error', implode('<br>', $errors));
            $this->redirect('/vlans/' . $id . '/edit');
        }

        try {
            $this->vlanService->updateVlanRule($id, [
                'domain' => $domain,
                'key' => $key,
                'user_type' => $userType,
                'vlan_id' => $vlanId,
                'priority' => $priority,
                'description' => $description,
                'enabled' => $enabled
            ]);

            // Log audit trail
            $this->logAudit('UPDATE_VLAN_RULE', 'vlan_rule', $id,
                'Updated VLAN rule: ' . $domain . ' (' . $userType . ') -> VLAN ' . $vlanId,
                $oldVlan,
                [
                    'domain' => $domain,
                    'key' => $key,
                    'user_type' => $userType,
                    'vlan_id' => $vlanId,
                    'priority' => $priority
                ]
            );

            $this->flashMessage('success', 'VLAN rule updated successfully');
            $this->redirect('/vlans');
        } catch (\Exception $e) {
            $this->flashMessage('error', 'Failed to update VLAN rule: ' . $e->getMessage());
            $this->redirect('/vlans/' . $id . '/edit');
        }
    }

    /**
     * Delete VLAN rule
     */
    public function delete(int $id): void
    {
        $this->requirePermission('vlans.delete');

        $vlan = $this->vlanService->getVlanRuleById($id);

        if (!$vlan) {
            $this->flashMessage('error', 'VLAN rule not found');
            $this->redirect('/vlans');
        }

        try {
            $this->vlanService->deleteVlanRule($id);

            // Log audit trail
            $this->logAudit('DELETE_VLAN_RULE', 'vlan_rule', $id,
                'Deleted VLAN rule: ' . $vlan['domain'] . ' (' . $vlan['user_type'] . ') -> VLAN ' . $vlan['vlan_id'],
                $vlan,
                null
            );

            $this->flashMessage('success', 'VLAN rule deleted successfully');
        } catch (\Exception $e) {
            $this->flashMessage('error', 'Failed to delete VLAN rule: ' . $e->getMessage());
        }

        $this->redirect('/vlans');
    }

    /**
     * Toggle VLAN rule enabled status
     */
    public function toggle(int $id): void
    {
        $this->requirePermission('vlans.edit');

        $vlan = $this->vlanService->getVlanRuleById($id);

        if (!$vlan) {
            $this->json(['success' => false, 'message' => 'VLAN rule not found'], 404);
            return;
        }

        try {
            $newStatus = !$vlan['enabled'];
            $this->vlanService->toggleVlanRule($id, $newStatus);

            // Log audit trail
            $this->logAudit('TOGGLE_VLAN_RULE', 'vlan_rule', $id,
                ($newStatus ? 'Enabled' : 'Disabled') . ' VLAN rule: ' . $vlan['domain'] . ' -> VLAN ' . $vlan['vlan_id'],
                ['enabled' => $vlan['enabled']],
                ['enabled' => $newStatus]
            );

            $this->json([
                'success' => true,
                'message' => 'VLAN rule ' . ($newStatus ? 'enabled' : 'disabled'),
                'enabled' => $newStatus
            ]);
        } catch (\Exception $e) {
            $this->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Bulk import VLAN rules from JSON
     */
    public function import(): void
    {
        $this->requirePermission('vlans.create');

        $jsonData = $this->getInput('json_data');

        if (empty($jsonData)) {
            $this->flashMessage('error', 'No JSON data provided');
            $this->redirect('/vlans');
        }

        try {
            $rules = json_decode($jsonData, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new \Exception('Invalid JSON format: ' . json_last_error_msg());
            }

            if (!is_array($rules)) {
                throw new \Exception('JSON data must be an array of rules');
            }

            $imported = 0;
            $errors = [];

            foreach ($rules as $index => $rule) {
                try {
                    $this->vlanService->createVlanRule([
                        'domain' => $rule['domain'] ?? '',
                        'key' => $rule['key'] ?? '',
                        'user_type' => $rule['Type'] ?? $rule['user_type'] ?? '',
                        'vlan_id' => (int)($rule['VLAN'] ?? $rule['vlan_id'] ?? 0),
                        'priority' => (int)($rule['priority'] ?? 100),
                        'description' => $rule['description'] ?? '',
                        'enabled' => $rule['enabled'] ?? true
                    ]);
                    $imported++;
                } catch (\Exception $e) {
                    $errors[] = "Rule " . ($index + 1) . ": " . $e->getMessage();
                }
            }

            // Log audit trail
            $this->logAudit('IMPORT_VLAN_RULES', 'vlan_rules', null,
                "Imported $imported VLAN rules from JSON",
                null,
                ['imported_count' => $imported, 'error_count' => count($errors)]
            );

            if ($imported > 0) {
                $message = "Successfully imported $imported VLAN rule(s)";
                if (!empty($errors)) {
                    $message .= " with " . count($errors) . " error(s): " . implode(', ', array_slice($errors, 0, 3));
                }
                $this->flashMessage('success', $message);
            } else {
                $this->flashMessage('error', 'Failed to import any rules: ' . implode(', ', $errors));
            }

        } catch (\Exception $e) {
            $this->flashMessage('error', 'Import failed: ' . $e->getMessage());
        }

        $this->redirect('/vlans');
    }

    /**
     * Export VLAN rules as JSON
     */
    public function export(): void
    {
        $this->requirePermission('vlans.view');

        $rules = $this->vlanService->getAllVlanRules();

        $export = [];
        foreach ($rules as $rule) {
            $export[] = [
                'domain' => $rule['domain'],
                'key' => $rule['key'],
                'Type' => $rule['user_type'],
                'VLAN' => $rule['vlan_id'],
                'priority' => $rule['priority'],
                'description' => $rule['description'] ?? '',
                'enabled' => (bool)$rule['enabled']
            ];
        }

        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="vlan-rules-' . date('Y-m-d') . '.json"');
        echo json_encode($export, JSON_PRETTY_PRINT);
        exit;
    }

    /**
     * Log audit trail
     */
    private function logAudit(string $action, string $resourceType, $resourceId, string $description, $oldValues, $newValues): void
    {
        $user = $this->auth->user();

        $this->db->execute(
            "INSERT INTO admin_audit_logs (admin_user_id, admin_username, action, resource_type, resource_id, description, ip_address, user_agent, old_values, new_values)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $user['id'],
                $user['username'],
                $action,
                $resourceType,
                $resourceId,
                $description,
                $_SERVER['REMOTE_ADDR'] ?? null,
                $_SERVER['HTTP_USER_AGENT'] ?? null,
                $oldValues ? json_encode($oldValues) : null,
                $newValues ? json_encode($newValues) : null
            ]
        );
    }
}
