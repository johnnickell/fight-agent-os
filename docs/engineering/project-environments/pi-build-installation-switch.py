"""Render the installation-switch checkpoint for one saved Pi Build."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    'Switch fight-project before first allocation | Existing implementation\nDotted arrows: runtime calls or results (some hops omitted)',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.25', 'nodesep': '0.5', 'ranksep': '0.55'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c',
               'height': '0.5', 'margin': '0.14,0.09'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    request = Node('Owning Pi terminal · workflow-extension.ts\n/fight-project-switch TASK-NNNNN\nCheck the saved assignment and both installations', nodeid='request')
    native = Node('Native fight-project process · ProjectEnvironment::run\nProjectCompose::requireUnallocated\nInspect exact assignment; do not allocate', nodeid='native')
    confirm = Node('Owning Pi terminal · workflow-extension.ts\nShow verified commands and ask for confirmation\nAfter Yes, repeat checks including allocation', nodeid='confirm')
    saved = Node('Native Pi session file\nComplete custom entry records old and new selections\nNo worker or runtime starts here', nodeid='saved')
    resume = Node('Build recovery · repair-owner.mjs\nReplay a complete decision or keep the saved choice\nHold on uncertainty or a missing successor', nodeid='resume')
    stage = Node('Build dispatch · stages.mjs\nBind the same command to the worker and name its runbook', nodeid='stage')

    request >> Edge(label='1. Read-only allocation via runProject') >> native
    native >> Edge(label='2. Unallocated → proceed; otherwise stop') >> confirm
    confirm >> Edge(label='3. Append only if confirmed and unchanged') >> saved
    saved >> Edge(label='4. Read when the operator resumes Build') >> resume
    resume >> Edge(label='5. Resolve the choice again at dispatch') >> stage
