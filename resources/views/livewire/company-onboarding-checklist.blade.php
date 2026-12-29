<div>
    @if ($visible)
        <div class="card mb-4 border-0 shadow-sm rounded-4 overflow-hidden">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <h5 class="fw-bolder mb-1">
                            <i class="fas fa-rocket text-primary me-2"></i>Getting Started
                        </h5>
                        <p class="text-muted small mb-0">
                            Finish these steps to get {{ $companyName ?: 'your workspace' }} ready.
                            You can skip a step and come back to it later.
                        </p>
                    </div>
                    <div class="text-end">
                        <span class="badge bg-primary fs-6">{{ $progress['percent'] }}%</span>
                        <div class="small text-muted">
                            {{ $progress['completed'] }} of {{ $progress['total'] }} steps done
                        </div>
                    </div>
                </div>

                <div class="progress mb-4" style="height: 8px;">
                    <div class="progress-bar bg-success" role="progressbar"
                         style="width: {{ $progress['percent'] }}%"
                         aria-valuenow="{{ $progress['percent'] }}"
                         aria-valuemin="0"
                         aria-valuemax="100"></div>
                </div>

                <div class="list-group list-group-flush">
                    @foreach ($tasks as $task)
                        <div class="list-group-item px-0 py-3 d-flex flex-wrap align-items-center gap-3"
                             wire:key="onboarding-task-{{ $task['key'] }}">
                            <div class="flex-shrink-0">
                                @if ($task['completed'])
                                    <span class="rounded-circle bg-success text-white d-inline-flex align-items-center justify-content-center"
                                          style="width: 38px; height: 38px;">
                                        <i class="fas fa-check"></i>
                                    </span>
                                @elseif ($task['skipped'])
                                    <span class="rounded-circle bg-secondary text-white d-inline-flex align-items-center justify-content-center"
                                          style="width: 38px; height: 38px;">
                                        <i class="fas fa-forward"></i>
                                    </span>
                                @else
                                    <span class="rounded-circle bg-light text-primary d-inline-flex align-items-center justify-content-center"
                                          style="width: 38px; height: 38px;">
                                        <i class="{{ $task['icon'] }}"></i>
                                    </span>
                                @endif
                            </div>

                            <div class="flex-grow-1 min-width-0">
                                <div class="fw-semibold">
                                    @if ($task['completed'])
                                        <s class="text-muted">{{ $task['title'] }}</s>
                                    @else
                                        {{ $task['title'] }}
                                    @endif
                                    @if ($task['skipped'])
                                        <span class="badge bg-light text-secondary ms-1">Skipped</span>
                                    @endif
                                </div>
                                <div class="small text-muted">{{ $task['description'] }}</div>
                            </div>

                            <div class="d-flex flex-wrap align-items-center gap-2">
                                @if ($task['completed'])
                                    @if (! $task['auto'])
                                        {{-- Manual tasks can be undone; auto-detected tasks
                                             reflect real setup data and would re-complete. --}}
                                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                                wire:click="reopen('{{ $task['key'] }}')">
                                            Undo
                                        </button>
                                    @else
                                        <span class="small text-muted" title="Completed automatically from your setup data">
                                            <i class="fas fa-circle-check me-1"></i>Auto-detected
                                        </span>
                                    @endif
                                @else
                                    <a href="{{ $task['url'] }}" class="btn btn-sm btn-primary">
                                        {{ $task['cta'] }}
                                    </a>

                                    @if ($task['pending'])
                                        <button type="button" class="btn btn-sm btn-outline-success"
                                                wire:click="complete('{{ $task['key'] }}')">
                                            Mark done
                                        </button>
                                        @if ($task['skippable'])
                                            <button type="button" class="btn btn-sm btn-outline-secondary"
                                                    wire:click="skip('{{ $task['key'] }}')">
                                                Skip
                                            </button>
                                        @endif
                                    @elseif ($task['skipped'])
                                        <button type="button" class="btn btn-sm btn-outline-primary"
                                                wire:click="reopen('{{ $task['key'] }}')">
                                            Resume
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-success"
                                                wire:click="complete('{{ $task['key'] }}')">
                                            Mark done
                                        </button>
                                    @endif
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="mt-3 small text-muted">
                    Prefer a guided walkthrough?
                    <a href="{{ route('onboarding.client') }}">Open the setup wizard</a>.
                </div>
            </div>
        </div>
    @endif
</div>
