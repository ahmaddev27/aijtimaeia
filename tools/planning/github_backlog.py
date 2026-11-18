"""Sync a backlog JSON file with GitHub issues and the project board, using batched GraphQL requests.

Each issue body ends with its backlog key (e.g. M1-03) and issues are matched by that key, so the script is
safe to re-run. It works in four passes, each one a few batched requests:
  1. create the missing issues in backlog order (top-level GraphQL mutations run one after another, so issue
     numbers follow the backlog);
  2. update issues whose title, body, labels or milestone differ from the backlog; this also turns dependency
     keys into issue links once the issues they point at exist;
  3. add every issue to the project board;
  4. set the estimate field of every board item.

The network here drops connections often. Reads are retried. After a failed write the state is read back from
GitHub and only the writes still needed are sent again, so a batch that partly reached GitHub never creates
duplicates. Issue numbers and URLs are written back to the backlog file.

Usage: python github_backlog.py <backlog.json> [--dry-run]
"""
import json
import re
import subprocess
import sys
import time
from dataclasses import dataclass, field
from typing import Callable

OWNER = "ahmaddev27"
REPO = "aijtimaeia"
PROJECT_NUMBER = 2
ESTIMATE_FIELD = "التقدير بالأيام"
SRS_URL = f"https://github.com/{OWNER}/{REPO}/blob/main/docs/SRS.md"
ATTEMPTS = 6
# Issue writes count against GitHub's content-creation limits, so they go in smaller batches.
ISSUE_BATCH_SIZE = 10
BOARD_BATCH_SIZE = 25
KEY_MARKER = "مفتاح المهمة في الخطة"
KEY_PATTERN = re.compile(KEY_MARKER + r": `(M\d-\d{2})`")

STATE_QUERY = """
query($owner: String!, $name: String!, $projectNumber: Int!, $estimateField: String!, $after: String) {
  repository(owner: $owner, name: $name) {
    id
    labels(first: 100) { nodes { id name } }
    milestones(first: 50, states: [OPEN, CLOSED]) { nodes { id title } }
    issues(first: 100, after: $after, states: [OPEN, CLOSED], orderBy: {field: CREATED_AT, direction: ASC}) {
      pageInfo { hasNextPage endCursor }
      nodes {
        id
        number
        title
        body
        labels(first: 30) { nodes { name } }
        milestone { title }
        projectItems(first: 20) {
          nodes {
            id
            project { id }
            fieldValueByName(name: $estimateField) { ... on ProjectV2ItemFieldNumberValue { number } }
          }
        }
      }
    }
  }
  user(login: $owner) {
    projectV2(number: $projectNumber) {
      id
      field(name: $estimateField) { ... on ProjectV2Field { id } }
    }
  }
}
"""


class GitHubError(RuntimeError):
    pass


@dataclass
class RemoteIssue:
    id: str
    number: int
    title: str
    body: str
    labels: frozenset
    milestone: str | None
    item_id: str | None = None
    estimate: float | None = None


@dataclass
class RemoteState:
    repository_id: str
    label_ids: dict
    milestone_ids: dict
    project_id: str
    estimate_field_id: str
    issues: dict = field(default_factory=dict)
    duplicates: list = field(default_factory=list)


@dataclass(frozen=True)
class DesiredIssue:
    title: str
    body: str
    labels: frozenset
    milestone: str


@dataclass
class Operation:
    input_type: str
    selection: str  # mutation field; "%s" is replaced by the name of its input variable
    input: dict
    on_success: Callable[[dict], None]
    summary: str


def graphql(query, variables):
    payload = json.dumps({"query": query, "variables": variables}, ensure_ascii=False)
    result = subprocess.run(["gh", "api", "graphql", "--input", "-"], input=payload,
                            capture_output=True, text=True, encoding="utf-8")
    try:
        response = json.loads(result.stdout)
    except json.JSONDecodeError:
        response = {}
    errors = response.get("errors")
    if result.returncode != 0 or errors or "data" not in response:
        detail = "; ".join(error.get("message", "") for error in errors) if errors else result.stderr.strip()[-300:]
        raise GitHubError(detail or f"gh exited with code {result.returncode}")
    return response["data"]


def read(query, variables):
    for attempt in range(1, ATTEMPTS + 1):
        try:
            return graphql(query, variables)
        except GitHubError as error:
            if attempt == ATTEMPTS:
                raise
            print(f"  read failed ({error}); retry {attempt}/{ATTEMPTS - 1}", file=sys.stderr, flush=True)
            time.sleep(3 * attempt)


def fetch_state():
    variables = {"owner": OWNER, "name": REPO, "projectNumber": PROJECT_NUMBER, "estimateField": ESTIMATE_FIELD, "after": None}
    state = None
    while True:
        data = read(STATE_QUERY, variables)
        repository, project = data["repository"], data["user"]["projectV2"]
        if state is None:
            if not project["field"]:
                raise SystemExit(f"project #{PROJECT_NUMBER} has no number field named «{ESTIMATE_FIELD}»")
            state = RemoteState(
                repository_id=repository["id"],
                label_ids={label["name"]: label["id"] for label in repository["labels"]["nodes"]},
                milestone_ids={milestone["title"]: milestone["id"] for milestone in repository["milestones"]["nodes"]},
                project_id=project["id"],
                estimate_field_id=project["field"]["id"],
            )
        for node in repository["issues"]["nodes"]:
            add_remote_issue(state, node)
        page = repository["issues"]["pageInfo"]
        if not page["hasNextPage"]:
            return state
        variables["after"] = page["endCursor"]


def add_remote_issue(state, node):
    match = KEY_PATTERN.search(node["body"] or "")
    if not match:
        return
    key = match.group(1)
    if key in state.issues:  # issues come oldest first, so the first one keeps the key
        state.duplicates.append((key, node["number"]))
        return
    item = next((item for item in node["projectItems"]["nodes"] if item["project"]["id"] == state.project_id), None)
    estimate = item["fieldValueByName"]["number"] if item and item["fieldValueByName"] else None
    state.issues[key] = RemoteIssue(
        id=node["id"],
        number=node["number"],
        title=node["title"],
        body=node["body"] or "",
        labels=frozenset(label["name"] for label in node["labels"]["nodes"]),
        milestone=(node["milestone"] or {}).get("title"),
        item_id=item["id"] if item else None,
        estimate=estimate,
    )


def run_mutations(operations):
    params = ", ".join(f"$in{index}: {operation.input_type}!" for index, operation in enumerate(operations))
    fields = "\n".join(f"  op{index}: " + operation.selection % f"in{index}" for index, operation in enumerate(operations))
    variables = {f"in{index}": operation.input for index, operation in enumerate(operations)}
    data = graphql(f"mutation({params}) {{\n{fields}\n}}", variables)
    return [data[f"op{index}"] for index in range(len(operations))]


def converge(plan, state, batch_size, dry_run):
    """Send the operations `plan` asks for until it asks for none; re-read GitHub after a failed batch."""
    failures = 0
    while True:
        operations = plan(state)
        if dry_run:
            for operation in operations:
                print(f"  would {operation.summary}")
            return state
        if not operations:
            return state
        batch = operations[:batch_size]
        try:
            results = run_mutations(batch)
        except GitHubError as error:
            failures += 1
            if failures == ATTEMPTS:
                raise
            print(f"  batch failed ({error}); re-reading GitHub, retry {failures}/{ATTEMPTS - 1}", file=sys.stderr, flush=True)
            time.sleep(min(60, 10 * failures))
            state = fetch_state()
            continue
        failures = 0
        for operation, result in zip(batch, results):
            operation.on_success(result)


def normalize(text):
    return text.replace("\r\n", "\n").strip()


def compose_body(issue, backlog_titles, state):
    sections = [issue["body"].strip()]
    if issue.get("depends_on"):
        lines = [f"- {reference(key, state)} {backlog_titles[key]}" for key in issue["depends_on"]]
        sections.append("## الاعتماديات\n" + "\n".join(lines))
    if issue.get("srs_refs"):
        refs = "، ".join(f"`{ref}`" for ref in issue["srs_refs"])
        sections.append(f"## مراجع المتطلبات\n{refs}\n\nالتفاصيل في [وثيقة المتطلبات]({SRS_URL}).")
    sections.append(f"## التقدير\n{issue['estimate_days']:g} يوم عمل")
    sections.append(f"<sub>{KEY_MARKER}: `{issue['key']}`</sub>")
    return "\n\n".join(sections) + "\n"


def reference(key, state):
    remote = state.issues.get(key)
    return f"#{remote.number}" if remote else f"`{key}`"


def desired_issue(issue, backlog, state):
    milestone_titles = {milestone["key"]: milestone["title"] for milestone in backlog["milestones"]}
    backlog_titles = {item["key"]: item["title"] for item in backlog["issues"]}
    return DesiredIssue(
        title=issue["title"],
        body=compose_body(issue, backlog_titles, state),
        labels=frozenset(issue["labels"]),
        milestone=milestone_titles[issue["milestone"]],
    )


def matches(remote, desired):
    return (remote.title == desired.title and remote.labels == desired.labels
            and remote.milestone == desired.milestone and normalize(remote.body) == normalize(desired.body))


def issue_input(state, desired):
    return {
        "title": desired.title,
        "body": desired.body,
        "labelIds": [state.label_ids[label] for label in sorted(desired.labels)],
        "milestoneId": state.milestone_ids[desired.milestone],
    }


def create_operation(state, key, desired):
    def on_success(result):
        created = result["issue"]
        state.issues[key] = RemoteIssue(created["id"], created["number"], desired.title, desired.body,
                                        desired.labels, desired.milestone)
        print(f"  created #{created['number']} {key}", flush=True)

    return Operation("CreateIssueInput", "createIssue(input: $%s) { issue { id number } }",
                     {"repositoryId": state.repository_id, **issue_input(state, desired)}, on_success, f"create {key}")


def update_operation(state, key, desired):
    remote = state.issues[key]

    def on_success(_result):
        remote.title, remote.body, remote.labels, remote.milestone = desired.title, desired.body, desired.labels, desired.milestone
        print(f"  updated #{remote.number} {key}", flush=True)

    return Operation("UpdateIssueInput", "updateIssue(input: $%s) { issue { id } }",
                     {"id": remote.id, **issue_input(state, desired)}, on_success, f"update #{remote.number} {key}")


def add_item_operation(state, key):
    remote = state.issues[key]

    def on_success(result):
        remote.item_id = result["item"]["id"]

    return Operation("AddProjectV2ItemByIdInput", "addProjectV2ItemById(input: $%s) { item { id } }",
                     {"projectId": state.project_id, "contentId": remote.id}, on_success, f"add #{remote.number} to the board")


def estimate_operation(state, key, days):
    remote = state.issues[key]

    def on_success(_result):
        remote.estimate = days

    return Operation("UpdateProjectV2ItemFieldValueInput", "updateProjectV2ItemFieldValue(input: $%s) { projectV2Item { id } }",
                     {"projectId": state.project_id, "itemId": remote.item_id, "fieldId": state.estimate_field_id,
                      "value": {"number": days}}, on_success, f"set the estimate of #{remote.number} to {days:g}")


def plan_creates(backlog, state):
    return [create_operation(state, issue["key"], desired_issue(issue, backlog, state))
            for issue in backlog["issues"] if issue["key"] not in state.issues]


def plan_updates(backlog, state):
    operations = []
    for issue in backlog["issues"]:
        if issue["key"] not in state.issues:
            continue
        desired = desired_issue(issue, backlog, state)
        if not matches(state.issues[issue["key"]], desired):
            operations.append(update_operation(state, issue["key"], desired))
    return operations


def plan_board_items(backlog, state):
    return [add_item_operation(state, issue["key"]) for issue in backlog["issues"]
            if issue["key"] in state.issues and state.issues[issue["key"]].item_id is None]


def plan_estimates(backlog, state):
    operations = []
    for issue in backlog["issues"]:
        remote = state.issues.get(issue["key"])
        days = float(issue["estimate_days"])
        if remote and remote.item_id and remote.estimate != days:
            operations.append(estimate_operation(state, issue["key"], days))
    return operations


def check_against_github(backlog, state):
    milestone_titles = {milestone["key"]: milestone["title"] for milestone in backlog["milestones"]}
    keys = {issue["key"] for issue in backlog["issues"]}
    problems = []
    for issue in backlog["issues"]:
        key = issue["key"]
        problems += [f"{key}: label «{label}» does not exist on GitHub" for label in issue["labels"] if label not in state.label_ids]
        if milestone_titles.get(issue["milestone"]) not in state.milestone_ids:
            problems.append(f"{key}: milestone {issue['milestone']} has no GitHub milestone with the same title")
        if not issue.get("body", "").strip():
            problems.append(f"{key}: empty body")
        problems += [f"{key}: depends on unknown key {dependency}" for dependency in issue.get("depends_on", []) if dependency not in keys]
    if problems:
        raise SystemExit("backlog does not match GitHub:\n" + "\n".join(problems))
    for key, number in state.duplicates:
        print(f"warning: #{number} repeats key {key} (kept #{state.issues[key].number}); close it by hand", file=sys.stderr)
    for key in sorted(state.issues.keys() - keys):
        print(f"warning: #{state.issues[key].number} has key {key}, which is no longer in the backlog", file=sys.stderr)


def write_back(backlog, state, path):
    for issue in backlog["issues"]:
        remote = state.issues.get(issue["key"])
        if remote:
            issue["number"] = remote.number
            issue["url"] = f"https://github.com/{OWNER}/{REPO}/issues/{remote.number}"
    with open(path, "w", encoding="utf-8", newline="\n") as handle:
        json.dump(backlog, handle, ensure_ascii=False, indent=2)
        handle.write("\n")


def main(argv):
    dry_run = "--dry-run" in argv
    paths = [arg for arg in argv if arg != "--dry-run"]
    if len(paths) != 1:
        raise SystemExit(__doc__)
    with open(paths[0], encoding="utf-8") as handle:
        backlog = json.load(handle)

    state = fetch_state()
    check_against_github(backlog, state)
    passes = [
        ("create missing issues", plan_creates, ISSUE_BATCH_SIZE),
        ("update changed issues", plan_updates, ISSUE_BATCH_SIZE),
        ("add issues to the board", plan_board_items, BOARD_BATCH_SIZE),
        ("set estimates", plan_estimates, BOARD_BATCH_SIZE),
    ]
    for title, plan, batch_size in passes:
        print(f"{title}:", flush=True)
        state = converge(lambda current, plan=plan: plan(backlog, current), state, batch_size, dry_run)

    if dry_run:
        return
    write_back(backlog, state, paths[0])
    synced = sum(1 for issue in backlog["issues"] if issue["key"] in state.issues)
    print(f"done: {synced}/{len(backlog['issues'])} issues on GitHub and the board")


if __name__ == "__main__":
    sys.stdout.reconfigure(encoding="utf-8")
    sys.stderr.reconfigure(encoding="utf-8")
    main(sys.argv[1:])
