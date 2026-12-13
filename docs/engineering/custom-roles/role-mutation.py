"""Render the protected entry and exact Role rename flow; see README.md for traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node


def step(label):
    return Edge(label=label, style="dotted", color="#185b9d", penwidth="2")


with Diagram(
    "Protected Role API and rename result | existing implementation\n"
    "Numbered dotted arrows show request and result flow. Source: README.md",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png",
    show=False,
    direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "17", "pad": "0.25",
                "ranksep": "0.35", "splines": "polyline"},
    node_attr={"shape": "box", "style": "rounded,filled", "fillcolor": "#eef4fa",
               "fontname": "DejaVu Sans", "fontsize": "12", "fixedsize": "false",
               "height": "0.45", "labelloc": "c", "margin": "0.14,0.08"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10"},
):
    with Cluster("Agent OS | matched HTTP entry", graph_attr={"bgcolor": "#f7faff"}):
        route = Node("Matched Role or Permission route\nRename: PATCH /api/v1/roles/{roleId}", nodeid="route")
        security = Node("ApiActionSecurity\nInspect declarations and authenticate\nCheck every exact permission, then call\nInstallationPermissionAdmission for each opt-in", nodeid="security")
        validation = Node("ApiInputValidation\nReject invalid input", nodeid="validation")
        action = Node("RenameRoleAction\nParse Role ID, name and caller revision", nodeid="action")
    compare = Node("Agent OS | RenameRoleAction\nCompare caller revision to predecessor\nReject stale intent, even for the same name", nodeid="compare")
    result = Node("Agent OS | RenameRoleAction and RoleMutationResponder\nSame name: return predecessor unchanged\nChanged name: return requested name and successor revision\nSafe HTTP 200, no-store; no readback", nodeid="result")
    predecessor = Node("Fight Access Control | GetRoleByIdHandler\nRead the RoleView predecessor", nodeid="predecessor", fillcolor="#eff8ee")
    command = Node("Fight Access Control | RenameCustomRoleHandler\nCheck revision and fence write or no-op in transaction\nOn change, commit Role and audit before success event", nodeid="command", fillcolor="#eff8ee")

    route >> step("1. Inspect matched Action metadata") >> security
    security >> step("2. Only if both checks pass") >> validation
    validation >> step("3. Forward validated rename") >> action
    action >> step("4. GetRoleById via registered QueryBus") >> predecessor
    predecessor >> step("5. Return predecessor through QueryBus") >> compare
    compare >> step("6. RenameCustomRole via registered CommandBus\nwith the original caller revision, even for no-op") >> command
    command >> step("7. On successful dispatch, assemble this request’s result") >> result
