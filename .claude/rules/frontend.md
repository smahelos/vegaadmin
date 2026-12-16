---
paths:
  - "resources/views/**"
  - "resources/js/**"
  - "resources/css/**"
  - "app/Livewire/**"
  - "app/View/**"
  - "vite.config.js"
---

# Frontend

Public frontend: Blade layouts and components, Livewire 3 (which ships Alpine), Tailwind 4 through Vite. Admin views follow `admin.md`. Assets build on the host: `npm run dev` (Vite dev server) or `npm run build`.

## Where behaviour lives

- Interaction that needs server data (lists, filters, sorting, pagination, forms that look things up) is a Livewire component in `app/Livewire/<Context>/`. A component is delivery: it runs use cases through the gate and renders DTOs (`architecture.md`). The first line of an action asks the same declaration (`$useCases->allowed(...)`) and answers 403 (`permissions.md`). Its public properties bound to the URL (`#[Url]`) are untrusted input — sort columns and directions are matched against an allowlist before use.
- A paginated list uses the `App\Livewire\Shared\Paginates` trait and renders its controls with `{{ $items->links() }}`; the one pagination view is `resources/views/livewire/pagination.blade.php`. No Livewire pagination themes, no hand-built page links.
- Purely local UI state (toggles, modals, tabs, dropdowns) is Alpine (`x-data`) in the Blade component that owns it.
- A dialog that confirms an action of a Livewire component is the exception: the component opens it, keeps the record in a `#[Locked]` property and renders it with `x-dialog` (`x-archive-dialog` for archiving). One mechanism serves the dialogs that need server data or validation and those that do not, and the confirmation acts on the record the component chose, not on an id the client sends.
- Remaining JavaScript is an ES module in `resources/js/`, imported through a Vite entry point. No inline `<script>` blocks with logic in Blade, no `window.*` globals for page code, no new standalone page scripts for something Livewire or Alpine covers.
- Behaviour shared by businesses, contacts and the parties of a document (party fields, validation, ARES lookup, prefill) exists once, in the Livewire form object `PartyDetailsForm` of the Party context.
- A document form is one Livewire component with form objects: one component creates and edits, each group of fields is a `Livewire\Form` holding its input rules (`ReceivedDocumentDetailsForm`), and the parties come from `SelectsDocumentParties` of the Party context.
- A large group of fields in a form (a party, a one-off account) shows as a summary in its card and is edited in a wide `x-dialog` that the component opens (`SelectsDocumentParties::editParty`): confirming validates the group, Cancel restores the values it had when the dialog opened, and a failed save opens the dialog of the first group with an error.
- A choice that switches what a card shows (a document type, active and archived records) is `x-tabs` on the card's top edge, not a select or buttons inside the card.

## Blade

- Views receive DTOs and presenter output; they never query, call models or compute domain values (totals, due dates, statuses).
- No `@php` blocks with logic; prepare the data in a presenter or a view component (`app/View/Components`).
- What the user may do is shown with `@allowed(CreateContact::class)`, which reads the use case's declaration (`permissions.md`). No `@can`, `$user->can()` or `userCan()`.
- PHP written in a template follows the chain and ternary rules of `php.md` (Readability). `tests/Feature/Architecture/BladeExpressionStyleTest.php` checks them on the compiled templates.
- Every user-facing string goes through `__()` (`translations.md`). Money is formatted by `MoneyFormatterInterface` (via presenter or `<x-money>`), dates by a locale-aware formatter — never `number_format()` or a fixed `d.m.Y`.
- Links use `route()` with the current locale.

## Styling

- Tailwind utility classes; repeated UI pieces are Blade components, not copied class lists.
- No inline `style=""` attributes; a value Tailwind cannot express goes into `resources/css/app.css`.
