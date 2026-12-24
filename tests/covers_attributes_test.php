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

namespace local_page;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * The functions the tests declare to cover exist.
 *
 * PHPUnit resolves the names only when it collects coverage, and there a missing one turns every
 * test of its class into a warning, so an ordinary run says nothing when a function is removed.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class covers_attributes_test extends \advanced_testcase {
    /**
     * Every function named by a CoversFunction attribute is defined by the plugin.
     *
     * @return void
     */
    public function test_every_covered_function_exists(): void {
        $root = dirname(__DIR__);
        $defined = [];
        $covered = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $path = substr($file->getPathname(), strlen($root) + 1);
            $code = file_get_contents($file->getPathname());
            if (str_starts_with($path, 'tests/')) {
                preg_match_all('~^#\[CoversFunction\(\'([^\']+)\'\)\]~m', $code, $matches);
                foreach ($matches[1] as $name) {
                    $covered[] = "{$path}: {$name}";
                }
            } else {
                preg_match_all('~^function (\w+)\(~m', $code, $matches);
                $defined += array_flip($matches[1]);
            }
        }

        $this->assertNotEmpty($covered, 'Precondition: some test declares the function it covers.');
        $missing = array_filter($covered, fn (string $entry): bool => !isset($defined[explode(': ', $entry)[1]]));
        $this->assertSame([], array_values($missing));
    }
}
