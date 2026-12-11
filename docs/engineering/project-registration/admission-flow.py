"""Render the selected HTTP admission flow; README.md owns its source trace."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

REVISION = "544623ba69919b36596cf590312a786866f664d2"

with Diagram(
    "Project, exceptional reference and Wayfinder admission | existing implementation\n"
    f"Source: {REVISION}\n"
    "Dotted arrows = runtime calls or continuation (see numbered steps); query returns omitted",
    filename=str(Path(__file__).with_suffix("")), outformat="png", show=False, direction="TB",
    graph_attr={
        "fontname": "DejaVu Sans", "fontsize": "16", "pad": "0.25", "labelloc": "t",
        "ranksep": "0.55", "nodesep": "0.28", "dpi": "110", "splines": "spline",
    },
    node_attr={
        "shape": "box", "style": "rounded,filled", "fillcolor": "white", "fixedsize": "false",
        "width": "0", "height": "0",
        "fontname": "DejaVu Sans", "fontsize": "12", "color": "#526474", "margin": "0.12,0.08",
    },
    edge_attr={"fontname": "DejaVu Sans", "fontsize": "10", "color": "#526474", "style": "dotted"},
):
    with Cluster("Agent OS | HTTP adapter", graph_attr={"bgcolor": "#eef4fa"}):
        security = Node("ApiActionSecurity\nAuthenticate and check the Action's permission", nodeid="security")
        entry = Node(
            "Project Actions (e.g. RegisterProjectAction)\n"
            "GenerateExceptionalReferenceAction\nWayfinder Actions via WayfinderAdmission",
            nodeid="entry",
        )
        workspace = Node("ProjectWorkspaceAdmission\nCheck initial Workspace and managed admin membership", nodeid="workspace")
        wayfinder = Node("WayfinderAdmission\nCheck the scoped Project", nodeid="wayfinder")
        denied = Node("Stop\nNo operation dispatch or reference quota charge", nodeid="denied")
        project_or_reference = Node(
            "Project Action dispatches its operation\n"
            "or reference Action calls\nExceptionalReferences.generate()",
            nodeid="project_or_reference",
        )
        wayfinder_ok = Node("Wayfinder Action dispatches its operation", nodeid="wayfinder_ok")

    initial = Node(
        "Agent OS Application\nFindInitialWorkspaceHandler\nReads the initial Workspace",
        nodeid="initial", fillcolor="#eff8ee",
    )
    authority = Node(
        "Fight Access Control package | Application\nGetRoleByIdHandler, then GetUserByIdHandler\nEach reads its own repository",
        nodeid="authority", fillcolor="#f4eef9",
    )
    active = Node(
        "Agent OS Application\nFindActiveProjectByIdHandler\nScoped repository read\nActive ProjectView or null",
        nodeid="active", fillcolor="#eff8ee",
    )

    security >> Edge(label="1: allowed → Action.handle()") >> entry
    security >> Edge(label="1: rejected before Action") >> denied
    entry >> Edge(label="2: require Workspace admission") >> workspace
    workspace >> Edge(label="2a: FindInitialWorkspace\nvia QueryBus (indirect)") >> initial
    workspace >> Edge(label="2b–c: role, then user query\nvia QueryBus (indirect)") >> authority
    workspace >> Edge(label="2d: scope or membership denied") >> denied
    workspace >> Edge(label="2d: allowed, Project or reference") >> project_or_reference
    workspace >> Edge(label="2d: Wayfinder allowed") >> wayfinder
    wayfinder >> Edge(label="3a: active Project query\nvia QueryBus (indirect)") >> active
    wayfinder >> Edge(label="3b: null → not found") >> denied
    wayfinder >> Edge(label="3b: active → dispatch") >> wayfinder_ok
