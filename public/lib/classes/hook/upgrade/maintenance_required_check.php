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

namespace core\hook\upgrade;

/**
 * Hook dispatched by the CLI upgrade to determine whether the pending upgrade needs maintenance mode (an outage).
 *
 * Maintenance is required while at least one reason is registered. Core registers a reason when the components have changed
 * (see {@see \core\upgrade\hook_callbacks::check_components_changed()}) at a high priority. Subscribers can add a reason with
 * {@see self::require_maintenance()}, and overrule reasons (including the core one, {@see self::REASON_COMPONENTS_CHANGED})
 * with {@see self::remove_reason()} or {@see self::clear_reasons()}.
 *
 * Callbacks run in priority order, so a later callback can overrule an earlier one.
 *
 * @package    core
 * @copyright  2026 Moodle Pty Ltd
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @since      Moodle 6.0
 */
#[\core\attribute\tags('upgrade')]
#[\core\attribute\label('Allows plugins to declare that an upgrade requires maintenance mode')]
final class maintenance_required_check {
    /** @var string Key of the reason registered by core when the components hash has changed. */
    public const REASON_COMPONENTS_CHANGED = 'core_components_changed';

    /** @var string[] Reasons why maintenance mode is required, indexed by reason key. */
    private array $reasons = [];

    /**
     * Declare that the upgrade requires maintenance mode.
     *
     * @param string $reason A human readable explanation of why maintenance mode is required.
     * @param string|null $key A unique key (for example the component name) so the reason can be removed later.
     *      If null, the reason cannot be targeted by {@see self::remove_reason()}.
     */
    public function require_maintenance(string $reason, ?string $key = null): void {
        if ($key === null) {
            $this->reasons[] = $reason;
        } else {
            $this->reasons[$key] = $reason;
        }
    }

    /**
     * Remove a previously registered reason, for example to overrule the core components changed reason.
     *
     * @param string $key The key the reason was registered with.
     */
    public function remove_reason(string $key): void {
        unset($this->reasons[$key]);
    }

    /**
     * Remove all registered reasons, declaring that maintenance mode is not required.
     *
     * Reasons registered by callbacks that run later will still apply.
     */
    public function clear_reasons(): void {
        $this->reasons = [];
    }

    /**
     * Whether a reason with the given key is currently registered.
     *
     * @param string $key
     * @return bool
     */
    public function has_reason(string $key): bool {
        return array_key_exists($key, $this->reasons);
    }

    /**
     * Whether any subscriber (or core) has declared that maintenance mode is required.
     *
     * @return bool
     */
    public function is_maintenance_required(): bool {
        return !empty($this->reasons);
    }

    /**
     * Get the reasons that maintenance mode is required.
     *
     * @return string[]
     */
    public function get_reasons(): array {
        return array_values($this->reasons);
    }
}
