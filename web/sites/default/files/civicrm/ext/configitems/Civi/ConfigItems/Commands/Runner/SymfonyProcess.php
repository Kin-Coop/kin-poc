<?php
/**
 * Copyright (C) 2021  Jaap Jansma (jaap.jansma@civicoop.org)
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU Affero General Public License for more details.
 *
 * You should have received a copy of the GNU Affero General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

namespace Civi\ConfigItems\Commands\Runner;

use Symfony\Component\Process\Process;

class SymfonyProcess implements CommandRunnerInterface {

  /**
   * @param array $cmd
   *  the command to run
   * @param string|null $cwd
   *  the current working directory
   * @param array|null $env
   *  extra environment variables (optional)
   * @return void
   * @throws \RuntimeException
   */
  public function run(array $cmd, ?string $cwd, ?array $env = null): void {
    $process = new Process($cmd, $cwd, $env);
    $process->run();
    if (!$process->isSuccessful()) {
      throw new \RuntimeException($process->getErrorOutput());
    }
  }

}
