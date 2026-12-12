"""Render the native Build recovery flow"""
from pathlib import Path

from diagrams import Diagram, Edge, Node

SOURCE = 'c9bbd416ba4d6a46362f03723ca3bee94ed14f45'

with Diagram(
    'Continue a Build by TASK ID\nExisting implementation · ' + SOURCE,
    filename=str(Path(__file__).with_suffix('')), outformat='png', show=False, direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'fontsize': '17', 'pad': '0.25', 'ranksep': '0.65', 'labelloc': 't'},
    node_attr={'fontname': 'DejaVu Sans', 'fontsize': '12', 'shape': 'box', 'style': 'rounded',
               'fixedsize': 'false', 'width': '2.9', 'height': '0.60', 'margin': '0.15', 'labelloc': 'c'},
    edge_attr={'fontname': 'DejaVu Sans', 'fontsize': '10'},
):
    terminal = Node('Native Pi terminal\nworkflow-extension.ts', nodeid='terminal')
    evidence = Node('Run and owner lookup · repair-owner.mjs\nMatch Pi history, ledger and context\nCheck the recorded checkout, branch and commit', nodeid='evidence')
    paused = Node('No dispatch or replacement\nUse the active owner or reconcile evidence', nodeid='paused')
    owner = Node('Original Pi session · workflow/access.mjs\nRe-select the original Build after inspection\nRefuse conflicting assignments', nodeid='owner')
    admission = Node('Stage admission · stages.mjs and history.mjs\nFirst stage: match the original prepared target and allowance\nAdvanced legacy Engineer: Review only', nodeid='admission')
    terminal >> Edge(label='1. Check the task lock and find the run', style='dotted') >> evidence
    evidence >> Edge(label='Lookup hold', style='dotted') >> paused
    evidence >> Edge(label='2. Claim the lock for the exact run\nOpen the original session', style='dotted') >> owner
    owner >> Edge(label='Conflicting selection', style='dotted') >> paused
    owner >> Edge(label='3. Coordinator requests the next stage\nNo replay or recovery debit', style='dotted') >> admission
    Node('Legend: dotted arrow = runtime interaction; this is not a verdict.', nodeid='legend', shape='note')
