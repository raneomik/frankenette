/**
 * Async job demo (home page): the run button dispatches the job (Naja signal) and opens the modal, reset to its
 * initial state; the consumer's steps arrive through Mercure (Turbo Streams) and scroll the console down, modal
 * open or not. The follow button reopens it as it is, while a job runs: shown on run (or by the page, for a job
 * running at load), hidden by the last line (data-job-end: finished or failed).
 * Elements are looked up on use: mercure-fixes.ts may swap their content (data-refetch-on-connect).
 */
class XJobDemo extends HTMLElement {
    connectedCallback(): void {
        const dialog = this.querySelector('dialog') as HTMLDialogElement;
        const log = this.querySelector('#job-demo-console') as HTMLElement;
        const follow = (): HTMLElement | null => this.querySelector('[data-job-demo-follow]');
        const initial = (part: string): string => this.querySelector<HTMLTemplateElement>(`[data-job-demo-initial="${part}"]`)?.innerHTML ?? '';

        this.addEventListener('click', (event: MouseEvent) => {
            const target = event.target as HTMLElement;

            if (target.closest('[data-job-demo-run]')) {
                (this.querySelector('#job-demo-progress') as HTMLElement).innerHTML = initial('progress');
                log.innerHTML = initial('console');
                follow()?.classList.remove('hidden');
                dialog.showModal();
            } else if (target.closest('[data-job-demo-follow]')) {
                dialog.showModal();
                log.scrollTo({top: log.scrollHeight}); // lines added while closed
            }
        });

        new MutationObserver(() => {
            log.scrollTo({top: log.scrollHeight, behavior: 'smooth'});
            log.querySelector('[data-job-end]') && follow()?.classList.add('hidden');
        }).observe(log, {childList: true});
    }
}

customElements.define('x-job-demo', XJobDemo);
