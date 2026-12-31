"""Render the trusted Console command flow described in README.md."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    "Trusted Console account commands | existing implementation\n"
    "Numbered dotted arrows show runtime interactions.",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png", show=False, direction="TB",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "pad": "0.3", "splines": "spline"},
    node_attr={"shape": "box", "fixedsize": "false", "height": "0.5", "fontname": "DejaVu Sans", "fontsize": "11"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10", "style": "dotted"},
):
    with Cluster("Atomic first Super Admin"):
        bootstrap = Node("BootstrapSuperAdminCommand\nLocal confirmation and retained User ID", nodeid="bootstrap")
        handler = Node("AccessControl BootstrapSuperAdminHandler", nodeid="bootstrap_handler")
        commit = Node(
            "One PostgreSQL transaction\n"
            "Eligibility guard, catalog, pending User and Roles,\n"
            "marked invitation and permanent evidence",
            nodeid="bootstrap_commit",
        )
        worker = Node("CredentialRecoveryRunner\nDiscovers due delivery after commit", nodeid="worker")

        bootstrap >> Edge(label="1. Indirect via synchronous CommandBus", style="dotted") >> handler
        handler >> Edge(label="2. Guard and commit", style="dotted") >> commit
        commit >> Edge(label="3. Committed work is due", style="dotted") >> worker

    with Cluster("Ordinary invitation and additive assignment"):
        ordinary = Node("InviteUserCommand / AddUserRoleCommand", nodeid="ordinary")
        coordinate = Node("InviteOrdinaryUserHandler / AddUserRoleHandler", nodeid="coordinate")
        apply = Node(
            "AccessControl InvitePendingUser / AssignRoleToUser\nIndependent package commits",
            nodeid="apply",
        )
        audit = Node("PostgresAuditEvidenceRepository\nSeparate evidence commit", nodeid="audit")

        ordinary >> Edge(label="1. Indirect via CommandBus", style="dotted") >> coordinate
        coordinate >> Edge(label="2. Indirect via CommandBus", style="dotted") >> apply
        coordinate >> Edge(label="3. Handler-owned transaction", style="dotted") >> audit
