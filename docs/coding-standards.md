# Coding Standards

## General Principles

- Prefer simplicity over abstraction.
- Follow existing patterns before introducing new ones.
- Keep files focused on a single responsibility.
- Avoid premature optimization.
- Write self-documenting code whenever possible.

## Language

- The application speaks Brazilian Portuguese: screens, API messages, dates and amounts.
- Code, comments, API fields and technical docs stay in English.
- Backend messages are written in English inside `__()` and translated in `backend/lang/pt_BR.json`; add new validated fields to the `attributes` of `lang/pt_BR/validation.php`.
- Frontend texts are written in Portuguese in the components. Use the helpers in `app/utils/format.ts` for dates and amounts, and `positionLabel` for position codes.

## Look

- The theme (palettes, fonts, radius) is defined in `frontend/app/assets/css/main.css`, and `app.config.ts` picks the palettes. Do not hard-code colours or fonts in components.
- Headings use the condensed display font on their own; add `font-display` to scores and big numbers.
- New areas get an item in the menu of `app/layouts/default.vue`.

## Naming Conventions

### Backend

- Classes: PascalCase
- Methods: camelCase
- Variables: camelCase
- Enums: PascalCase with an `Enum` suffix (e.g. `RoleEnum`); the file name must match the class name
- Database tables: snake_case plural
- Database columns: snake_case
- Array indexes: snake_case

Examples:

- players
- financial_transactions
- attendance_confirmations
- $user['player_id']

#### Reserved keyword: the match entity

The soccer "match" entity is named `GameMatch` (model, table `game_matches`,
columns such as `game_match_id`, enum `GameMatchStatusEnum`, factories, tests
and docs). Never use `Match`: it is a reserved keyword in PHP 8+ (the `match`
expression), so `class Match` is a fatal parse error. Use `GameMatch` /
`GameMatchTeam` consistently across every layer.

### Frontend

- Components: PascalCase
- Composables: useXxx
- Services: XxxService
- Types: XxxType

Examples:

- PlayerCard.vue
- useAttendance.ts
- MatchService.ts

## Backend Standards

- Business rules belong in Services.
- Controllers should remain thin annd use invokables.
- Validation must use Form Requests.
- Authorization must use Policies.
- Avoid direct database queries in Controllers.
- Prefer Eloquent relationships over manual joins when reasonable.
- Avoid whereHas, use join instead.
- Always specify the columns to select in queries; never rely on `select *`.
- Cross-cutting, stateless utility classes live in `app/Helpers` (`App\Helpers`),
  e.g. `ApiResponse` for the standard JSON envelopes.
- Wrap database writes in a transaction (`DB::transaction`), including
  single-statement writes, so persistence stays consistent and the pattern is
  uniform across Services.

### Migrations

- Never edit an existing migration. Always add a new migration for schema
  changes, unless explicitly asked otherwise.

## Frontend Standards

- Pages should focus on composition and orchestration.
- Business logic belongs in Composables.
- API communication belongs in Services.
- Reusable UI belongs in Components.
- Avoid duplicated logic across pages.

## Container Standards

- All services must run through Docker Compose.
- Local development must not require PHP, Node.js or MySQL installed on the host machine.
- Environment variables must be provided through .env files.

## API Standards

- RESTful endpoints.
- Use /api/v1 prefix.
- Return JSON only.
- Use pagination for collection endpoints.
- Use consistent error responses.

Example:

{
"message": "Validation failed",
"errors": {}
}

## Testing Standards

### Backend

- Use Pest.
- Test Services and API endpoints.
- Cover business rules with automated tests.

### Frontend

- Use Vitest.
- Test composables and critical components.

## Git Standards

Branch naming:

- feature/<issue-number>-description
- fix/<issue-number>-description
