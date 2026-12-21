<?php

declare(strict_types=1);

namespace App\Http\Requests\Backend;

/**
 * Window "Edit" of an existing dataset that has no recorded version yet. The first save records its current file
 * as the first version and stores the details with it. Nothing is required, for an old dataset little is known.
 */
class UpdateExistingDatasetVersionRequest extends UpdateFileVersionRequest {}
