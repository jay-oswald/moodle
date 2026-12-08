<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace core\hook\upgrade;

/**
 * Tests for the maintenance_required_check hook.
 *
 * @package    core
 * @copyright  2026 Moodle Pty Ltd
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(maintenance_required_check::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\core\upgrade\hook_callbacks::class)]
final class maintenance_required_check_test extends \advanced_testcase {
    /**
     * Maintenance is not required unless a subscriber says so.
     */
    public function test_not_required_by_default(): void {
        $hook = new maintenance_required_check();
        $this->assertFalse($hook->is_maintenance_required());
        $this->assertSame([], $hook->get_reasons());
    }

    /**
     * Core requires maintenance only when the hash of the components differs from the recorded one.
     */
    public function test_core_components_changed_callback(): void {
        global $CFG;
        $this->resetAfterTest();

        $CFG->allcomponenthash = \core_component::get_all_component_hash();
        $hook = new maintenance_required_check();
        \core\upgrade\hook_callbacks::check_components_changed($hook);
        $this->assertFalse($hook->is_maintenance_required());

        $CFG->allcomponenthash = 'different';
        \core\upgrade\hook_callbacks::check_components_changed($hook);
        $this->assertTrue($hook->has_reason(maintenance_required_check::REASON_COMPONENTS_CHANGED));

        // An unset hash (no upgrade has completed yet) also counts as changed.
        unset($CFG->allcomponenthash);
        $hook = new maintenance_required_check();
        \core\upgrade\hook_callbacks::check_components_changed($hook);
        $this->assertTrue($hook->is_maintenance_required());
    }

    /**
     * A subscriber dispatched through the manager can require maintenance.
     */
    public function test_subscriber_requires_maintenance(): void {
        $manager = \core\di::get(\core\hook\manager::class);
        $manager->phpunit_redirect_hook(
            maintenance_required_check::class,
            fn(maintenance_required_check $hook) => $hook->require_maintenance('Test reason'),
        );

        $hook = $manager->dispatch(new maintenance_required_check());
        $this->assertTrue($hook->is_maintenance_required());
        $this->assertSame(['Test reason'], $hook->get_reasons());
    }

    /**
     * Reasons can be removed by key, including the core one, so a subscriber can overrule them.
     */
    public function test_reasons_can_be_removed(): void {
        $hook = new maintenance_required_check();
        $hook->require_maintenance('Core reason', maintenance_required_check::REASON_COMPONENTS_CHANGED);
        $hook->require_maintenance('Plugin reason', 'test_plugin');
        $this->assertTrue($hook->has_reason(maintenance_required_check::REASON_COMPONENTS_CHANGED));
        $this->assertCount(2, $hook->get_reasons());

        $hook->remove_reason(maintenance_required_check::REASON_COMPONENTS_CHANGED);
        $this->assertFalse($hook->has_reason(maintenance_required_check::REASON_COMPONENTS_CHANGED));
        $this->assertTrue($hook->is_maintenance_required());
        $this->assertSame(['Plugin reason'], $hook->get_reasons());

        $hook->remove_reason('test_plugin');
        $this->assertFalse($hook->is_maintenance_required());
    }

    /**
     * Clearing removes every reason, but later callbacks can add new ones.
     */
    public function test_clear_reasons(): void {
        $hook = new maintenance_required_check();
        $hook->require_maintenance('Unkeyed reason');
        $hook->clear_reasons();
        $this->assertFalse($hook->is_maintenance_required());

        $hook->require_maintenance('Later reason');
        $this->assertSame(['Later reason'], $hook->get_reasons());
    }
}
