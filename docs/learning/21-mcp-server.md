# Lesson 21 — An MCP server: letting Claude read the firm's data (part 1)

## The law behind it, in plain English

*(Simplified for understanding. It's not legal advice.)*

**AI tools are allowed, with care.** The ABA's Formal Opinion 512 (2024) says lawyers may use generative AI, but they keep every usual duty:
- **Competence** (Rule 1.1): understand what the tool does and where it can be wrong. It can't replace the lawyer's judgment.
- **Confidentiality** (Rule 1.6): know where client information goes, and whether the AI company keeps it or learns from it. Before putting client information into a tool that *learns* from what it's given, get the client's informed consent. Many lawyers add a line about AI tools to their engagement letter.
- **Supervision** (Rules 5.1 and 5.3): the lawyer checks the AI's output, the same way she would check a new paralegal's work.

**What that means for this feature:**
- **Which Claude plan matters.** Claude's business plans (Team, Enterprise, and the API) are not used to train models. Personal plans have a setting that allows training, which has to be switched off. The free plan is not for client work. The choice is the lawyer's; our job is to be clear about what goes where.
- **We send as little as possible.** The tools return names and roles, never phone numbers, emails, dates of birth, notes or money.
- **Deadlines stay human-checked.** The server tells Claude that "unconfirmed" deadlines haven't been checked, and that it must never work out a court deadline itself.
- **Everything is logged.** Every tool call is in the audit log: who, which tool, with what arguments.
- **Demo data only for now.** As with the rest of staging, no real client data before the M7 security review.

---

## What we built
- **An MCP server** at `POST /mcp` (backend), with three **read-only** tools:
  - `search_matters`: find matters by title, reference, docket number or a person's name.
  - `get_matter`: one matter in full: stage, people and roles, deadlines (with their rule and confirmation status), open tasks, upcoming hearings.
  - `upcoming_deadlines`: overdue items and the next N days across open matters, plus every deadline still **waiting for a date** (a trigger date like "petition filed" isn't entered yet). The dashboard pins those on commitment cases, so the AI must never skip them either.
- **Access tokens**: `php artisan mcp:token you@example.test` prints a token that can *only* use the MCP server. `--revoke` deletes it.
- **Every tool call is audit-logged** (`mcp.tool_called`).
- **Tests** for the door (no token, the browser cookie, the wrong kind of token) and for each tool, including firm isolation and the fields that must never leak.

## Try it

### 1. Get a token
In `backend/`, with the demo data loaded:
```bash
php artisan mcp:token lawyer@demo.test
```
Copy the long token it prints. It's shown once; only a hash is kept. Treat it like a password.

### 2a. Look at it with the MCP Inspector (a test tool with buttons)
```bash
composer serve                                   # the API on http://localhost:8000
npx @modelcontextprotocol/inspector              # opens a page in your browser
```
In the Inspector: transport **Streamable HTTP**, URL `http://localhost:8000/mcp`, and under *Authentication* a header `Authorization: Bearer <your token>`. **Connect → Tools → List tools**, then run `upcoming_deadlines`. You're seeing exactly what Claude sees.

### 2b. Or ask Claude Code
```bash
claude mcp add --transport http alison-burgess http://localhost:8000/mcp \
  --header "Authorization: Bearer <your token>"
```
Then ask: *"Using alison-burgess, what's due in the next two weeks?"* Watch Claude pick a tool, call it, and answer from your demo data.

### 3. Check the audit log
Log in as the owner → **Settings → Audit log**: there's an `mcp.tool_called` row for every question.

Claude Desktop and claude.ai's "Add custom connector" need the sign-in screen from part 2, because they don't let you paste a token.

## Concepts

### MCP: a menu of tools for an AI
On its own, Claude only knows what's typed into the chat. MCP (Model Context Protocol) is a standard way for an app to offer it tools: *"here's what I can do, and what each tool needs."* Claude reads the menu, decides which tool fits the question, and sends a request; our code runs it and sends data back; Claude writes the answer.

```
"What's due this week?"  →  Claude reads the tool list
                          →  calls upcoming_deadlines {days: 7}
                          →  our server checks the token, queries (firm-scoped), audit-logs
                          →  returns JSON
                          →  Claude: "You have 2 deadlines: ..."
```
The AI never touches the database. It can only ask, and our code decides what it gets.

### It's JSON-RPC over HTTP
Under the hood, every message is a small JSON object: `{"jsonrpc":"2.0","id":1,"method":"tools/list"}` asks for the menu, and `"method":"tools/call"` with a tool name and arguments runs one. The `laravel/mcp` package handles this protocol, so we only write tool classes. (Our HTTP tests send these messages directly.)

### A tool = a description + a schema + `handle()`
```php
#[Name('upcoming_deadlines')]
#[Description('What is due across the firm’s open matters ...')]   // Claude reads this to decide when to use it
#[IsReadOnly]                                                       // a hint: this tool changes nothing
class UpcomingDeadlines extends FirmTool
{
    public function schema(JsonSchema $schema): array               // the inputs, as JSON Schema
    {
        return ['days' => $schema->integer()->min(1)->max(60)->default(7)];
    }

    protected function run(Request $request, User $user): Response  // the work
    { ... return Response::json([...]); }
}
```
**The description is a prompt.** It's the only thing Claude knows about the tool, so it says what the tool returns, what to pass, and how to talk about the result ("say so when a deadline is unconfirmed").

**The schema is a hint, not a guarantee.** Claude usually follows it, but we still `validate()` the arguments like any request: an AI's input is user input.

### One base class for the safety rules (the "template method" pattern)
`FirmTool::handle()` runs for every tool: it checks the user still belongs to a firm, writes the audit row, *then* calls the tool's own `run()`. New tools get the safety rules for free and can't forget them. Firm isolation needs no new code at all: the token logs the user in, and the `FirmScope` from lesson 01 does the rest, just as it does for the website.

### Tokens with abilities (Sanctum personal access tokens)
`$user->createToken('mcp', ['mcp:use'])` makes a long random token and stores only its **hash** (like a password). Our `RequireMcpToken` middleware insists on a real token *with* the `mcp:use` ability: no token is a 401, a token made for something else is a 403. The route lives in `routes/ai.php`, outside the `api` group, so **the browser's login cookie doesn't work there** either. Only a token does. That's deliberate: a website you're logged into can't quietly call the MCP server for you.

### Data minimisation for AI
Whatever a tool returns goes to the AI company. So each tool returns the fewest fields that answer the question. Tests prove the private fields stay out (`assertDontSee('maria@example.test')`).

## 🔦 Syntax spotlight: PHP attributes (`#[...]`)
**What they are:** labels you stick on a class, method or property. They're data *about* the code, and they don't run anything on their own.

```php
#[Name('search_matters')]
#[IsReadOnly]
class SearchMatters extends FirmTool { ... }
```

**Who reads them:** other code, using PHP's *reflection* (code that inspects code). Here `laravel/mcp` reads `#[Name]` and `#[Description]` to build the tool list it sends to Claude. You've already used some: the models' `#[Fillable([...])]` is the same idea.

**Why use them instead of a property** like `protected string $name = '...'`: they keep "facts about this class" visually separate from its behaviour, and they're checked by PHP (a typo in the attribute's class name is an error, not a silently ignored property). `laravel/mcp` accepts both. We use attributes, like the package's own generator does.

**Writing your own:** an attribute is just a class marked `#[Attribute]`:
```php
#[Attribute(Attribute::TARGET_CLASS)]
class IsReadOnly { public function __construct(public bool $value = true) {} }
```

## Things I hit (worth remembering)
- **`laravel/mcp` was already installed**, as a dependency of Laravel Boost (Boost is itself an MCP server, for coding assistants). It's now a direct dependency, because production installs without dev packages (`composer install --no-dev` in the Dockerfile).
- **The package loads `routes/ai.php` by itself**, outside the `web` and `api` groups. That's why the session cookie doesn't reach `/mcp`, which is what we want.
- **Sanctum's own ability check lets a logged-in session through.** Its `CheckAbilities` middleware treats a browser session as "allowed everything" (a `TransientToken`). A test that logged in with `actingAs()` sailed through with no token at all. `/mcp` has no session in real life, so it couldn't happen there, but security shouldn't hang on a routing detail. So `RequireMcpToken` checks for a real `PersonalAccessToken` explicitly. *Write the test for the attack you're worried about; sometimes it fails and teaches you something.*
- **We named the ability `mcp:use`** because it's the OAuth scope name `laravel/mcp` uses, so part 2 slots in.
- **Testing the end-to-end check found a real gap:** the first version left out deadlines with no date yet, the very ones the dashboard pins on commitment cases. Now they're always listed (`waiting_for_a_date`).
- **Testing tools without HTTP:** `FirmServer::actingAs($user)->tool(SearchMatters::class, [...])` runs a tool directly and gives `assertSee`, `assertDontSee` and `assertHasErrors`. The HTTP tests cover the door (tokens), and these cover the tools.

## Coming in part 2: "Claude wants to access your Alison Burgess account"
OAuth, like Gmail in lesson 18, but this time **we're the one handing out keys**:
- Laravel **Passport** turns the backend into an OAuth server. `laravel/mcp` already ships the discovery routes (`Mcp::oauthRoutes()`) that Claude looks for.
- In claude.ai or Claude Desktop: **Settings → Connectors → Add custom connector**, paste the address, log in with your normal password **and 2FA**, see our consent screen, click **Allow**.
- A **Connected apps** list in Settings to disconnect Claude at any time.
- Then the `mcp:token` command becomes a developer-only shortcut.

## Your turn
Add a fourth tool, **`list_open_tasks`**: the open (not done) tasks across open matters, optionally only the ones assigned to the person asking (`mine: true`).
1. Create `app/Mcp/Tools/ListOpenTasks.php`, extending `FirmTool`. `UpcomingDeadlines` is the closest thing to copy.
2. Give it `#[Name('list_open_tasks')]`, a clear `#[Description]` and `#[IsReadOnly]`.
3. Schema: `mine` (boolean, default false). Validate it in `run()`.
4. Return title, due date, assignee name, and the matter's reference and title. No more.
5. Add it to `$tools` in `FirmServer`, and add `'list_open_tasks'` to `test_an_mcp_token_lists_the_tools`.
6. Tests in `McpServerTest`: it lists open tasks; it leaves out done tasks; `mine: true` shows only yours; another firm's tasks never appear; the call is audit-logged.

Open a PR when it's green, and I'll review it.

## Interview questions
- *What is MCP, and why does it exist?* An open protocol for giving AI applications tools and data. Before it, every AI app needed its own plugin format; now one server works with any MCP client (Claude, ChatGPT, Cursor, IDEs).
- *What are the three things an MCP server can offer?* Tools (actions the model can call), resources (data it can read) and prompts (ready-made instructions the user picks).
- *How do you stop an AI tool from leaking another customer's data?* The same way as for any API: authenticate the caller, scope every query to their tenant in the data layer, return the minimum fields, and test it, including a test that tries to read another tenant's record.
- *Is a tool's JSON Schema enough validation?* No. The model usually follows it, but its arguments are untrusted input. Validate on the server.
- *Why separate tokens from the session cookie?* Different trust: a token is given to one client for one purpose (scoped by abilities) and can be revoked on its own; accepting the cookie would let any page the user has open make calls with their full session.
- *What's the template method pattern?* A base class fixes the steps of an algorithm (`handle()`: check, log, run) and lets subclasses fill in one step (`run()`). Good for rules every subclass must follow.
