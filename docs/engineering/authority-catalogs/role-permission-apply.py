"""Render the staged role permission flow; see CUSTOM_ROLES.md for source traces."""
from pathlib import Path

from diagrams import Diagram, Edge, Node


def step(label, **options):
    return Edge(label=label, style="dotted", color="#1c5486", fontcolor="#153f66", **options)


with Diagram(
    "Revision-bound Role Permission Apply | existing implementation\n"
    "Dotted arrows show calls or outcomes. Revision and traces: CUSTOM_ROLES.md",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png",
    show=False,
    direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "15", "pad": "0.3",
                "nodesep": "0.4", "ranksep": "0.62", "splines": "spline", "dpi": "120"},
    node_attr={"shape": "box", "style": "rounded,filled", "fillcolor": "white",
               "fontname": "DejaVu Sans", "fontsize": "12", "color": "#526474",
               "fontcolor": "#17212b", "fixedsize": "false", "height": "0.6"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10", "penwidth": "2"},
):
    shared = "#eef4fa"
    host = "#f8f2e8"
    server = "#eff8ee"
    panel = Node("Shared React | RolePermissions\nStage locally from verified membership or catalog pages", nodeid="panel", fillcolor=shared)
    visit = Node("Agent OS host | ApplicationView\nHold one outstanding Apply across refreshes", nodeid="visit", fillcolor=host)
    service = Node("Shared React | RolesPage + CustomRoleService\nCheck visit, query and authority before each write", nodeid="service", fillcolor=shared)
    action = Node("Agent OS HTTP | API gate and grant/revoke Action\nAuthorize this request; parse the expected revision", nodeid="action", fillcolor=server)
    read = Node("Agent OS HTTP | RolePermissionOutcome\nRegistered GetRoleById: coherent membership and revision\nDifferent revision: 409, no command", nodeid="read", fillcolor=server)
    handler = Node("Access Control | GrantPermissionToCustomRoleHandler\nand RevokePermissionFromCustomRoleHandler\nTransaction checks expected revision, including on no-ops\nStale: 409, no mutation | Change: persist and audit together", nodeid="handler", fillcolor=server)
    response = Node("Agent OS HTTP | RolePermissionOutcome + RoleMutationResponder\nNo-op: expected revision | Change: its successor\nNo post-command Role read", nodeid="response", fillcolor=server)
    stop = Node("Shared React | CustomRoleService + RolesPage\nStop on conflict, denial, uncertainty or retirement\nDo not replay; discard the draft", nodeid="stop", fillcolor=shared)
    handoff = Node("Agent OS host | ApplicationView\nCheck the visit, sign-in and fresh read access\nShow confirmed, unconfirmed and unsent intents as applicable", nodeid="handoff", fillcolor=host)
    reread = Node("Shared React | RolesPage + CatalogService\nReread membership if the original query is current", nodeid="reread", fillcolor=shared)

    panel >> step("1  Apply with the displayed membership revision") >> visit
    visit >> step("2  Admit if no Apply is outstanding") >> service
    service >> step("3  PUT or DELETE: confirm: true, expected_revision") >> action
    action >> step("4  Read through the query bus before dispatch") >> read
    read >> step("5  Matching token: dispatch via sync command bus") >> handler
    handler >> step("6  Handler succeeds before HTTP replies") >> response
    response >> step("7  Use only confirmed data.revision\nfor the next request", constraint="false") >> service
    service >> step("8  Finish the sequence or stop early") >> stop
    stop >> step("9  Refresh access after attempts; hand off the result") >> handoff
    handoff >> step("10  Reopen for the original query") >> reread
