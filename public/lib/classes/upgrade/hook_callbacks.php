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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace core\upgrade;

use core\hook\upgrade\maintenance_required_check;

/**
 * Hook callbacks for core upgrade.
 *
 * @package    core
 * @copyright  2026 Moodle Pty Ltd
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_callbacks {
    /**
     * Require maintenance mode if the hash of all components differs from the one recorded at the last upgrade.
     *
     * @param maintenance_required_check $hook
     */
    public static function check_components_changed(maintenance_required_check $hook): void {
        global $CFG;

        // The hash is not set until the first upgrade has completed.
        $previoushash = $CFG->allcomponenthash ?? '';

        if (\core_component::get_all_component_hash() !== $previoushash) {
            $hook->require_maintenance(
                get_string('cliupgradecomponentschanged', 'core_admin'),
                maintenance_required_check::REASON_COMPONENTS_CHANGED,
            );
        }
    }
}
