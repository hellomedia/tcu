<?php

namespace Pack\Status\Check;

/**
 * A check with a measure worth reading even when everything works (hit rate...): shown on its page,
 * 200 or 500
 */
interface InfoCheckInterface extends CheckInterface
{
    /**
     * Called after run()
     *
     * @return list<string> the page is public: nothing to hide in there
     */
    public function getInfos(): array;
}
