<?php

declare(strict_types=1);

namespace STS\Docent\Http\Controllers\Admin;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use STS\Docent\Contact\ContactForm;
use STS\Docent\Contact\Models\ContactMessage;
use STS\Docent\DocentManager;

/**
 * The admin inbox for stored contact messages. The admin gate lets someone
 * into the panel; reading messages also takes the inbox gate, because they
 * hold customer names and emails. Like share links, an undefined gate admits
 * nobody. Every lookup goes through the current site's messages, so an ID
 * from another site is a 404.
 */
final class MessagesController
{
    private const STATUSES = ['open', 'handled', 'all'];

    public function __construct(
        private readonly ContactForm $form,
        private readonly DocentManager $docent,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize();

        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : 'open';

        $messages = $this->form->messages()
            ->when($status === 'open', fn ($query) => $query->whereNull('handled_at'))
            ->when($status === 'handled', fn ($query) => $query->whereNotNull('handled_at'))
            ->latest('created_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('docent::admin-messages', [
            'docent' => $this->docent,
            'messages' => $messages,
            'status' => $status,
            'counts' => [
                'open' => $this->form->messages()->whereNull('handled_at')->count(),
                'handled' => $this->form->messages()->whereNotNull('handled_at')->count(),
            ],
            'retention' => $this->form->retentionDays(),
        ]);
    }

    public function show(int $message): View
    {
        return view('docent::admin-message', [
            'docent' => $this->docent,
            'message' => $this->find($message),
        ]);
    }

    public function handle(int $message): RedirectResponse
    {
        $this->find($message)->markHandled();

        return redirect($this->docent->route('admin.messages'))->with('docent.status', 'Marked as handled.');
    }

    public function reopen(int $message): RedirectResponse
    {
        $this->find($message)->reopen();

        return redirect($this->docent->route('admin.messages.show', ['message' => $message]))->with('docent.status', 'Moved back to open.');
    }

    public function destroy(int $message): RedirectResponse
    {
        $this->find($message)->delete();

        return redirect($this->docent->route('admin.messages'))->with('docent.status', 'Message deleted.');
    }

    private function authorize(): void
    {
        abort_unless($this->form->inboxReadable(), 403);
    }

    private function find(int $id): ContactMessage
    {
        $this->authorize();

        return $this->form->messages()->findOrFail($id);
    }
}
