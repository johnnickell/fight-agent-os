"""Render the invitation read boundaries described in README.md."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    "Invitation reads | existing implementation\n"
    "Source: e729e0207f796c758f03a5f799048a05878b662a\n"
    "Dotted arrow: indirect runtime call through the configured QueryBus",
    filename=str(Path(__file__).with_suffix("")),
    outformat="png", show=False, direction="LR",
    graph_attr={"fontname": "DejaVu Sans", "fontsize": "16", "pad": "0.3", "splines": "polyline"},
    node_attr={"shape": "box", "fixedsize": "false", "height": "0.5", "fontname": "DejaVu Sans", "fontsize": "11"},
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10"},
):
    with Cluster("Agent OS Adapter | Admission and mail transport"):
        issue = Node("IssueInvitationAction", nodeid="issue")
        targets = Node("ReadInvitationStatusAction\nRetryInvitationAction / ResendInvitationAction\nCorrectInvitationAction", nodeid="targets")
        mail = Node("InvitationMailProvider", nodeid="mail")
    with Cluster("Agent OS Application | Invitation"):
        occupancy = Node("IsInvitationEmailInUseHandler\nOnly returns yes or no", nodeid="occupancy")
    with Cluster("Access Control | Package-owned reads"):
        user = Node("GetUserByIdHandler\nSafe UserView", nodeid="user")
        delivery = Node("FindCredentialDeliveryStatusHandler\nSafe exact-generation status", nodeid="delivery")

    issue >> Edge(label="Canonical email occupancy", style="dotted") >> occupancy
    targets >> Edge(label="Required User lookup", style="dotted") >> user
    mail >> Edge(label="Generation ID → routing User ID only", style="dotted") >> delivery
