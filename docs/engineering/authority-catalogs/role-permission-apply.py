"""Render the staged role permission flow; see CUSTOM_ROLES.md for source traces."""
from pathlib import Path

from diagrams import Diagram, Edge, Node


def step(label, **options):
    return Edge(label=label, style="dotted", color="#1c5486", fontcolor="#153f66", **options)


with Diagram(
    "Role permission changes | existing runtime flow\n"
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
    panel = Node("Shared React | RolePermissions\nStage from verified membership or catalog pages", nodeid="panel", fillcolor=shared)
    visit = Node("Agent OS host | ApplicationView\nHold one outstanding Apply across refreshes", nodeid="visit", fillcolor=host)
    service = Node("Shared React | RolesPage + CustomRoleService\nCheck page, query and authority before each write", nodeid="service", fillcolor=shared)
    action = Node("Agent OS server | API gate + Action\nAuthorize each write and dispatch its command", nodeid="action", fillcolor="#eff8ee")
    stop = Node("Shared React | CustomRoleService\nStop on retirement, denial or uncertainty; never replay", nodeid="stop", fillcolor=shared)
    handoff = Node("Agent OS host | ApplicationView\nCheck the visit, sign-in and fresh read access\nShow the result or discard it", nodeid="handoff", fillcolor=host)
    reread = Node("Shared React | Fresh RolesPage + CatalogService\nReread membership if the original query is current", nodeid="reread", fillcolor=shared)

    panel >> step("1  Stage locally; request Apply") >> visit
    visit >> step("2  Admit if no Apply is outstanding") >> service
    service >> step("3  One PUT or DELETE, confirm: true") >> action
    action >> step("4  Confirmed null result permits next check", constraint="false") >> service
    service >> step("5  End after last write or stop early") >> stop
    stop >> step("6  Refresh access; hand off the result") >> handoff
    handoff >> step("7  Reopen the panel for the original query") >> reread
