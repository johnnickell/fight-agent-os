"""Render the Users-list role Apply and reconciliation path."""

from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

REVISION = "0cab8f0a4d45f5c309a081366c3340f0cfbd1797"


def flow(label):
    return Edge(label=label, style="dotted", color="#334155", fontname="DejaVu Sans")


with Diagram(
    "Users-list role Apply — existing implementation\n"
    f"{REVISION}\nDotted arrow: runtime step or result",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png",
    show=False,
    direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "15", "pad": "0.35", "labelloc": "t", "splines": "polyline"},
    node_attr={"fontname": "DejaVu Sans", "shape": "box", "fixedsize": "false", "height": "0.55"},
):
    with Cluster("Shared @fight/react"):
        draft = Node("UsersPage → ManageUserRoles\nRead fresh assignments and paged roles; stage only", nodeid="draft")
        writes = Node("UserAdministrationService.applyRoles\nResolve removal IDs; check access for each write", nodeid="writes")
        settle = Node("Stop or finish; count confirmed writes\nNever replay or infer membership", nodeid="settle")
        recovery = Node("AccountSession / SessionCoordinator\nInvalidate Users; restore session on HTTP 401", nodeid="recovery")
        reread = Node("UsersPage → UserDirectoryService\nFresh authorized rows or separate read error", nodeid="reread")

    with Cluster("Agent OS"):
        server = Node("AssignUserRoleAction / RemoveUserRoleAction\nExisting server admission; one role per request", nodeid="server")
        notice = Node("ApplicationView\nKeep only the result for this Users visit", nodeid="notice")
        visible = Node("Show the result only to the same verified operator\nDiscard on logout, operator change or navigation", nodeid="visible")

    draft >> flow("1 Apply; confirm Super Admin separately") >> writes
    writes >> flow("2 PUT or DELETE for one role") >> server
    server >> flow("3 Reply (if received)") >> writes
    writes >> flow("4 All confirmed or first stop") >> settle
    settle >> flow("5 Report under the submitting authentication") >> notice
    settle >> flow("6 Then request reconciliation separately") >> recovery
    notice >> flow("7c Release notice after verification") >> visible
    recovery >> flow("7a Verify access before reread") >> reread
    recovery >> flow("7b Verify the current operator") >> visible
