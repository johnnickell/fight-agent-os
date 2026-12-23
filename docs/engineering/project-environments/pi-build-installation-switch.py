"""Render automatic installation selection for one saved Pi Build."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    'Select fight-project on ordinary Build resume | Existing implementation\nDotted arrows: runtime calls or results (some hops omitted)',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.25', 'nodesep': '0.5', 'ranksep': '0.55'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c',
               'height': '0.5', 'margin': '0.14,0.09'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    request = Node('Owning Pi terminal · workflow-extension.ts\n/skill:build TASK-NNNNN', nodeid='request')
    resume = Node('Build recovery · repair-owner.mjs\nRead selection history, managed pilot and settled Work', nodeid='resume')
    native = Node('Native fight-project · ProjectEnvironment\nResolve registration and inspect exact allocation', nodeid='native')
    saved = Node('Native Pi session\nAppend a changed choice; leave earlier decisions intact', nodeid='saved')
    stage = Node('Build dispatch · stages.mjs\nRead the same checkpoint; bind command and runbook', nodeid='stage')
    retain = Node('Allocated or recovering: keep the owning command\nUncertain: hold without changing the selection', nodeid='retain')
    recycle = Node('Owning fight-project · ProjectEnvironment\nRemove disposable runtime, keep source and Build history', nodeid='recycle')

    request >> Edge(label='1. Resume the original assignment') >> resume
    resume >> Edge(label='2. Query only for an eligible change') >> native
    native >> Edge(label='3a. Unallocated and assignment unchanged') >> saved
    native >> Edge(label='3b. Allocated or uncertain') >> retain
    saved >> Edge(label='4. Continue normal Build') >> stage
    retain >> Edge(label='Separate owner action, only if settled') >> recycle
    recycle >> Edge(label='Verified unallocated: ordinary resume', constraint='false') >> request
