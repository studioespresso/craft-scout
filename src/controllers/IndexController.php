<?php

namespace rias\scout\controllers;

use CraftCms\Cms\Http\RespondsWithFlash;
use CraftCms\Cms\Support\Flash;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\Request;
use rias\scout\engines\Engine;
use rias\scout\jobs\ImportIndex;
use rias\scout\Scout;
use rias\scout\utilities\ScoutUtility;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Scout Indices utility's actions.
 */
class IndexController
{
    use RespondsWithFlash;

    public function flush(Request $request): Response
    {
        $engine = $this->getEngine($request);
        $engine->flush();

        return $this->asSuccess("Flushed index {$engine->scoutIndex->indexName}", redirect: $this->utilityUrl());
    }

    public function import(Request $request): Response
    {
        $engine = $this->getEngine($request);

        return $this->asSuccess($this->runImport($engine), redirect: $this->utilityUrl());
    }

    public function refresh(Request $request): Response
    {
        $engine = $this->getEngine($request);
        $engine->flush();

        return $this->asSuccess("Flushed index {$engine->scoutIndex->indexName}. {$this->runImport($engine)}", redirect: $this->utilityUrl());
    }

    public function updateSettings(Request $request): Response
    {
        $engine = $this->getEngine($request);
        if (! $engine->scoutIndex->indexSettings) {
            Flash::error("Skipped {$engine->scoutIndex->indexName}, no index settings configured");

            return redirect($this->utilityUrl());
        }
        $engine->updateSettings($engine->scoutIndex->indexSettings);

        return $this->asSuccess("Updated settings for index {$engine->scoutIndex->indexName}", redirect: $this->utilityUrl());
    }

    public function dumpSettings(Request $request): Response
    {
        $engine = $this->getEngine($request);
        $content = json_encode($engine->getSettings(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return response()->streamDownload(fn () => print ($content), "scout-{$engine->scoutIndex->indexName}-settings.json", [
            'Content-Type' => 'application/json',
        ]);
    }

    private function runImport(Engine $engine): string
    {
        if (Scout::$plugin->getSettings()->queue) {
            ImportIndex::dispatch($engine->scoutIndex->indexName);

            return "Queued job to update element(s) in {$engine->scoutIndex->indexName}";
        }

        $count = $engine->import();

        return "Updated {$count} element(s) in {$engine->scoutIndex->indexName}";
    }

    private function getEngine(Request $request): Engine
    {
        $index = (string) $request->input('index');
        $engine = Scout::$plugin->getSettings()->getEngines()->first(fn (Engine $engine) => $engine->scoutIndex->indexName === $index);
        abort_if($engine === null, 404, "Unknown index “{$index}”");

        return $engine;
    }

    private function utilityUrl(): string
    {
        return Url::cpUrl('utilities/'.ScoutUtility::id());
    }
}
