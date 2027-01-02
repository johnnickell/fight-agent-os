from pathlib import Path

from diagrams import Diagram, Edge, Node


with Diagram(
    "Ordinary HTTP invitation — existing implementation",
    filename=str(Path(__file__).with_suffix("")),
    show=False,
    direction="TB",
    graph_attr={
        "fontname": "DejaVu Sans",
        "pad": "0.25",
        "splines": "spline",
        "label": "Ordinary HTTP invitation — existing implementation\n"
        "Dotted arrows: numbered runtime interactions",
        "labelloc": "t",
    },
    node_attr={
        "fontname": "DejaVu Sans", "shape": "box", "fixedsize": "false", "height": "0.65", "labelloc": "c",
        "margin": "0.16,0.12",
    },
    edge_attr={"fontname": "DejaVu Sans", "style": "dotted"},
):
    action = Node("Agent OS HTTP adapter\nIssueOrdinaryInvitationAction\nPOST /api/v1/invitations", nodeid="action")
    bus = Node("Configured CommandBus\nFight Common command pipeline", nodeid="bus")
    handler = Node("Access Control v0.14.0\nInvitePendingUserHandler", nodeid="handler")
    transaction = Node(
        "Agent OS PostgreSQL transaction\nDbalTransactionalUnitOfWork (Fight Common)\n"
        "Pending User + managed ROLE_USER\nGrant + queued delivery + USER_INVITED audit",
        nodeid="transaction",
    )
    subscriber = Node(
        "Access Control v0.14.0\nInvitationDeliverySubscriber\nDispatches DeliverUserInvitation via CommandBus",
        nodeid="subscriber",
    )

    action >> Edge(label="1  Execute InvitePendingUser once") >> bus
    bus >> Edge(label="2  Route to registered handler (indirect)") >> handler
    handler >> Edge(label="3  Commit atomically") >> transaction
    handler >> Edge(label="4  After step 3 commits:\nUserInvited via EventDispatcher (indirect)") >> subscriber
