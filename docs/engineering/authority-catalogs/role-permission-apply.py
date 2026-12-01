"""Render the staged role permission flow; see CUSTOM_ROLES.md for source traces."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node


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
    with Cluster("Shared React browser", graph_attr={"bgcolor": "#eef4fa"}):
        panel = Node("RolePermissions\nVerified membership for removals\nVerified catalog pages load on request for additions", nodeid="panel")
        service = Node("RolesPage + CustomRoleService\nCheck mounted visit, query and authority before every write", nodeid="service")
        stop = Node("Stop on retired visit, lost authority, denial or uncertainty\nDo not roll back or replay a dispatched write", nodeid="stop")
        reread = Node("RolesPage + CatalogService\nRefresh authority; report and reread in the current visit if allowed", nodeid="reread")

    with Cluster("Agent OS server", graph_attr={"bgcolor": "#eff8ee"}):
        action = Node("API gate + grant/revoke Action\nAuthorize each request and dispatch the existing command", nodeid="action")

    panel >> step("1  Stage locally; Apply confirms") >> service
    service >> step("2  One PUT or DELETE, confirm: true") >> action
    action >> step("3  Confirmed null result permits next check", constraint="false") >> service
    service >> step("4  End after last write or stop early") >> stop
    stop >> step("5  Reconcile after attempted writes") >> reread
