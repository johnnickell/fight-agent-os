"""Render the role membership request and confirmed-write reread; see README.md."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node


def step(label, **options):
    return Edge(label=label, style="dotted", color="#1c5486", fontcolor="#153f66", **options)


with Diagram(
    "Role membership | existing runtime flow\n"
    "Dotted arrows show calls or returned data. Source revision and traces: README.md",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png",
    show=False,
    direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "15", "pad": "0.3",
                "nodesep": "0.7", "ranksep": "0.75", "splines": "spline", "dpi": "120"},
    node_attr={"shape": "box", "style": "rounded,filled", "fillcolor": "white",
               "fontname": "DejaVu Sans", "fontsize": "12", "color": "#526474",
               "fontcolor": "#17212b", "fixedsize": "false", "width": "2.4", "height": "0.65"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10", "penwidth": "2"},
):
    with Cluster("Browser | shared React and Agent OS host", graph_attr={"bgcolor": "#eef4fa"}):
        mutation = Node("CustomRoleService\nExplicit grant or revoke", nodeid="mutation")
        refresh = Node("AuthorityCache and\nApplicationJourney", nodeid="refresh")
        page = Node("RolesPage\nRead-only permission inspection", nodeid="page")
        client = Node("CatalogService + ApiClient", nodeid="client")

    with Cluster("Agent OS | HTTP adapter", graph_attr={"bgcolor": "#eff8ee"}):
        admission = Node("Matched-Action gate\nREAD_ROLES + READ_PERMISSIONS", nodeid="admission")
        action = Node("GetRoleMembershipAction\nBoth installation checks; validate RoleId", nodeid="action")
        response = Node("CatalogResponder\nRoleMembershipData", nodeid="response")

    with Cluster("Access Control | queries via configured QueryBus", graph_attr={"bgcolor": "#fff7e6"}):
        queries = Node("GetRoleById → assigned IDs\nGetPermissionById → safe definitions", nodeid="queries")

    mutation >> step("M1  Request authority refresh after attempt\n(write sent once to existing HTTP Action)") >> refresh
    refresh >> step("M2  On confirmed success and fresh access,\nstart a new inspection at step 1") >> page
    page >> step("1  Request membership for selected role") >> client
    client >> step("2  GET /api/v1/roles/{roleId}/permissions") >> admission
    admission >> step("3  Invoke only after current permission checks") >> action
    action >> step("4  Indirect dispatch; role first,\nthen each assigned definition") >> queries
    action >> step("5  Map the returned Views") >> response
    response >> step("6  Return safe no-store JSend data", constraint="false") >> client
    client >> step("7  Return validated assignments", constraint="false") >> page
